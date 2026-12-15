<?php

namespace App\Console\Commands;

use App\Classes\OutSourceImporter\OutSourceImporterFeatureOSMPoi;
use App\Http\Facades\OsmClient;
use App\Models\App;
use App\Models\EcMedia;
use App\Models\EcPoi;
use App\Models\User;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class UpdatePOIFromOsm extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'geohub:update_pois_from_osm
                            {user_email : the mail of the user of which the POIs must be updated}
                            {--osmid=}
                            {--ec_poi_id= : the ID of the specific POI to update}
                            {--dry-run : simulate the featured image update without downloading or saving anything}
                            {--align-gallery : detach from the gallery the Wikimedia-origin media that are not the feature image}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Loops through all the pois belonging to the user identified by user_email. If the parameter osmid is not null, it performs some sync operations from OSM to GEOHUB.';

    protected $errorPois = [];

    protected $osmid;

    protected $dryRun = false;

    /**
     * oc:9087: when true, the gallery of every POI with a wikimedia_commons tag is aligned
     * with its feature image (see alignGalleryIfRequested()).
     */
    protected $alignGallery = false;

    protected $alignedPoisCount = 0;

    protected $detachedMediaCount = 0;

    /**
     * Provider of the out source features created by the OSM POI sync: a media linked to one
     * of them comes from Wikimedia Commons.
     */
    private const OSM_POI_PROVIDER = OutSourceImporterFeatureOSMPoi::class;

    /**
     * Author of the media created by this command (see updateFeatureImageFromWikimedia()).
     */
    private const COMMAND_MEDIA_USER_ID = 1;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Print an info message to the console and persist it to the
     * 'update_pois_from_osm' daily log channel, so every run (scheduled
     * or manual) leaves a record on disk, not just on stdout.
     */
    private function logInfo(string $message): void
    {
        $this->info($message);

        try {
            Log::channel('update_pois_from_osm')->info($message);
        } catch (Throwable $e) {
            // A failure writing to the dedicated log channel (disk full, permissions,
            // a lock during daily rotation) must never abort the command itself —
            // that would be exactly the kind of silent, batch-halting failure this
            // ticket set out to eliminate, just moved to a different code path.
        }
    }

    /**
     * Print an error message to the console and persist it to the
     * 'update_pois_from_osm' daily log channel, so every run (scheduled
     * or manual) leaves a record on disk, not just on stdout.
     */
    private function logError(string $message): void
    {
        $this->error($message);

        try {
            Log::channel('update_pois_from_osm')->error($message);
        } catch (Throwable $e) {
            // See logInfo(): a broken log channel must not abort the command.
        }
    }

    /**
     * Persist a diagnostic-only message to the dedicated log channel, without
     * printing it to the console — for internal notes that were never meant
     * to be user-visible output.
     */
    private function logChannelOnly(string $level, string $message): void
    {
        try {
            Log::channel('update_pois_from_osm')->{$level}($message);
        } catch (Throwable $e) {
            // See logInfo(): a broken log channel must not abort the command.
        }
    }

    /**
     * Consistent poi identification string for log messages: poi id, name,
     * and osmid.
     */
    private function poiContext(EcPoi $poi): string
    {
        return 'poi:'.$poi->id.' "'.$poi->name.'" (osmid: '.$poi->osmid.')';
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $userEmail = $this->argument('user_email');
        $this->osmid = $this->option('osmid');
        $this->dryRun = (bool) $this->option('dry-run');
        $this->alignGallery = (bool) $this->option('align-gallery');
        $ecPoiId = $this->option('ec_poi_id');
        if ($ecPoiId) {
            $poi = EcPoi::find($ecPoiId);
            if (! $poi) {
                $this->logError('Poi not found');

                return 1;
            }
            $this->updatePoiData($poi);
            $this->logAlignGalleryTotals();

            return in_array($poi, $this->errorPois, true) ? 1 : 0;
        }
        if ($userEmail == null) {
            $this->logError('Please provide a user email');

            return 0;
        }

        // Find the user based on the provided email
        $user = User::where('email', $userEmail)->first();

        if (! $user) {
            $this->logError('User not found');

            return 0;
        }

        // Retrieve all pois belonging to the user
        $pois = EcPoi::where('user_id', $user->id)->get();

        $this->logInfo('Updating pois for user '.$user->name.' ('.$user->email.')...');

        foreach ($pois as $poi) {
            // Update the data for each poi and save the pois that were not updated
            if ((! empty($poi->osmid) && empty($this->osmid)) || (! empty($this->osmid) && $poi->osmid == $this->osmid)) {
                $this->updatePoiData($poi);
            }
        }
        // print to terminal all the pois not updated
        if (! empty($this->errorPois)) {
            foreach ($this->errorPois as $poi) {
                $this->logError($this->poiContext($poi).' not updated.');
            }
        }
        if (! $this->dryRun) {
            $this->generatePoisJson($user);
        }

        $this->logAlignGalleryTotals();
        $this->logInfo('Finished.');

        return empty($this->errorPois) ? 0 : 1;
    }

    private function generatePoisJson($user)
    {
        // Find the App instance based on the user_id of the first updated POI
        $apps = App::where('user_id', $user->id)->get();

        if ($apps->isEmpty()) {
            $this->logInfo('No apps found for user: '.$user->email);
        } else {
            foreach ($apps as $app) {
                $this->logInfo('Generating App POIs for App ID: '.$app->id.'...');

                try {
                    $app->GenerateAppPois();
                    $this->logInfo('App POIs generated successfully for App ID: '.$app->id);
                } catch (Exception $e) {
                    $this->logError('Error generating App POIs for App ID: '.$app->id.': '.$e->getMessage());
                }
            }
        }
    }

    // Update the data for a single poi
    private function updatePoiData(EcPoi $poi)
    {
        $this->logInfo('Updating '.$this->poiContext($poi).'...');

        try {
            // Retrieve the geojson data from OSM based on the poi's osmid
            $osmPoi = json_decode(OsmClient::getGeojson('node/'.$poi->osmid), true);
            // if $osmPoi['_api_url'] is empty log error and skip the poi
            if (empty($osmPoi['_api_url'])) {
                $this->logError('Error while retrieving data from OSM for '.$this->poiContext($poi).' (https://api.openstreetmap.org/api/0.6/node/'.$poi->osmid.'.json). Url not valid');
                array_push($this->errorPois, $poi);

                return;
            }
        } catch (Exception $e) {
            $this->logError('Error while retrieving data from OSM for '.$this->poiContext($poi).'. Error: '.$e->getMessage());
            array_push($this->errorPois, $poi);

            return;
        }

        $hasWikimediaTag = array_key_exists('properties', $osmPoi) && is_array($osmPoi['properties']) && array_key_exists('wikimedia_commons', $osmPoi['properties']);
        if ($hasWikimediaTag) {
            $this->updateFeatureImageFromWikimedia($poi, $osmPoi);
        }

        if (! $this->dryRun) {
            try {
                if (! isset($osmPoi['properties']) || ! is_array($osmPoi['properties'])) {
                    throw new Exception('Missing or invalid "properties" in OSM data for '.$this->poiContext($poi));
                }
                $this->updatePoiAttribute($poi, $osmPoi, 'ele', 'ele');
                $this->updatePoiAttribute($poi, $osmPoi, 'ref', 'ref');
                $this->updatePoiName($poi, $osmPoi);
                $this->updatePoiGeometry($poi, $osmPoi);
            } catch (Throwable $e) {
                $this->logError('Error updating attributes for '.$this->poiContext($poi).'. Error: '.$e->getMessage());
                array_push($this->errorPois, $poi);
                // The data from OSM did arrive: the gallery is aligned anyway (oc:9087, R10).
                $this->alignGalleryIfRequested($poi, $hasWikimediaTag);

                return;
            }

            // Set the 'skip_geomixer_tech' field to true if the 'ele' attribute was updated
            if ($poi->isDirty('ele')) {
                $poi->skip_geomixer_tech = true;
                $this->logInfo($this->poiContext($poi).' ele updated. Skip_geomixer_tech set to true.');
            }
            // Save the updated poi
            $poi->save();
            $this->logInfo($this->poiContext($poi).' updated.');
        }

        // Also when the feature image is up to date or the Wikimedia update failed (oc:9087, R4, R10).
        $this->alignGalleryIfRequested($poi, $hasWikimediaTag);
    }

    /**
     * oc:9087: detach from the gallery the Wikimedia-origin media that are not the feature
     * image, and make sure the feature image is in the gallery. Only the pivot rows change:
     * the EcMedia records and their files stay. With --dry-run nothing is written.
     */
    private function alignGalleryIfRequested(EcPoi $poi, bool $hasWikimediaTag): void
    {
        if (! $this->alignGallery || ! $hasWikimediaTag) {
            return;
        }

        // The feature image saved in the database: when the attributes update fails the POI is
        // not saved, and a feature image associated only in memory must not be used.
        $featureImageId = $poi->getRawOriginal('feature_image');
        if (empty($featureImageId)) {
            return;
        }

        $prefix = ($this->dryRun ? '[dry-run]' : '').'[align-gallery] '.$this->poiContext($poi);

        try {
            $galleryMedia = $poi->ecMedia()->get();
            $providers = DB::table('out_source_features')
                ->whereIn('id', $galleryMedia->pluck('out_source_feature_id')->filter()->all())
                ->pluck('provider', 'id');

            $toDetach = $galleryMedia->filter(function (EcMedia $media) use ($featureImageId, $providers) {
                return $media->id != $featureImageId && $this->isWikimediaOriginMedia($media, $providers->all());
            });
            $featureImageInGallery = $galleryMedia->contains('id', $featureImageId);

            if ($toDetach->isEmpty() && $featureImageInGallery) {
                return;
            }

            foreach ($toDetach as $media) {
                $this->logInfo($prefix.($this->dryRun ? ' would detach' : ' detached').' media:'.$media->id.' '.$media->url);
            }
            if (! $featureImageInGallery) {
                $this->logInfo($prefix.($this->dryRun ? ' would attach' : ' attached').' feature image media:'.$featureImageId);
            }

            if (! $this->dryRun) {
                if ($toDetach->isNotEmpty()) {
                    $poi->ecMedia()->detach($toDetach->pluck('id')->all());
                }
                if (! $featureImageInGallery) {
                    $poi->ecMedia()->attach($featureImageId);
                }
            }

            $this->alignedPoisCount++;
            $this->detachedMediaCount += $toDetach->count();
        } catch (Throwable $e) {
            $this->logError('Error aligning the gallery of '.$this->poiContext($poi).': '.$e->getMessage());
            array_push($this->errorPois, $poi);
        }
    }

    /**
     * oc:9087, R1: a media comes from Wikimedia if it is linked to an out source feature of the
     * OSM POI sync, or if it was created by this command (COMMAND_MEDIA_USER_ID, no out source
     * feature). Limit: a photo uploaded from Nova by user 1 without emulating the client looks
     * exactly like a record of this command.
     *
     * @param  array<int, string>  $providers  provider of each out source feature, by id
     */
    private function isWikimediaOriginMedia(EcMedia $media, array $providers): bool
    {
        if (! empty($media->out_source_feature_id)) {
            return ($providers[$media->out_source_feature_id] ?? null) === self::OSM_POI_PROVIDER;
        }

        return (int) $media->user_id === self::COMMAND_MEDIA_USER_ID;
    }

    private function logAlignGalleryTotals(): void
    {
        if (! $this->alignGallery) {
            return;
        }

        if ($this->dryRun) {
            $this->logInfo('[dry-run][align-gallery] POIs: '.$this->alignedPoisCount.', media that would be detached: '.$this->detachedMediaCount);
        } else {
            $this->logInfo('[align-gallery] POIs: '.$this->alignedPoisCount.', media detached: '.$this->detachedMediaCount);
        }
    }

    // Update attribute of the poi if it exists in the OSM data
    private function updatePoiAttribute(EcPoi $poi, array $osmPoi, string $poiAttributeKey, string $osmPropertyKey)
    {
        try {
            $value = $osmPoi['properties'][$osmPropertyKey];
            if (array_key_exists($osmPropertyKey, $osmPoi['properties']) && $value != null) {

                if ($osmPropertyKey == 'ref') { // per scelta vogliamo che sia code e non ref
                    $poiAttributeKey = 'code';
                }

                if ($osmPropertyKey == 'ele') {
                    $value = preg_replace('/[^0-9.]/', '', $value);
                }

                $poi->$poiAttributeKey = $value;
            }
        } catch (Exception $e) {
            $this->logChannelOnly('error', 'Error updating attribute for '.$this->poiContext($poi)."\n ERROR: ".$e->getMessage());
        }
    }

    private function updatePoiGeometry(EcPoi $poi, array $osmPoi)
    {
        $poi->geometry = DB::raw("ST_GeomFromGeojson('".json_encode($osmPoi['geometry']).")')");
        $poi->save();
    }

    // Update the name of the poi if the 'name' key exists in the OSM data
    private function updatePoiName(EcPoi $poi, array $osmPoi)
    {
        $name_array = [];

        if (array_key_exists('ref', $osmPoi['properties']) && ! empty($osmPoi['properties']['ref'])) {
            array_push($name_array, $osmPoi['properties']['ref']);
        }
        if (array_key_exists('name', $osmPoi['properties']) && ! empty($osmPoi['properties']['name'])) {
            array_push($name_array, $osmPoi['properties']['name']);
        }
        if (! empty($name_array)) {
            $poi->name = implode(' - ', $name_array);
        }
    }

    private function updateFeatureImageFromWikimedia(EcPoi $poi, array $osmPoi): void
    {
        $wikimediaCommonsTitle = $osmPoi['properties']['wikimedia_commons'];
        $metadataUrl = 'https://commons.wikimedia.org/w/api.php?action=query&prop=imageinfo&iiprop=timestamp|url|sha1&format=json&titles='.rawurlencode($wikimediaCommonsTitle);

        try {
            $this->logInfo('Making HTTP request to: '.$metadataUrl);
            $metadataResponse = Http::withHeaders([
                'User-Agent' => config('geohub.wikimedia_user_agent'),
            ])->timeout(30)->withOptions(['connect_timeout' => 10])->get($metadataUrl);

            $responseData = json_decode($metadataResponse->body(), true);

            if ($responseData === null) {
                $this->logError('Invalid JSON response from Wikimedia Commons for '.$this->poiContext($poi));
                array_push($this->errorPois, $poi);

                return;
            }

            if (! isset($responseData['query']['pages'])) {
                $this->logError('No pages found in Wikimedia Commons response for '.$this->poiContext($poi));
                array_push($this->errorPois, $poi);

                return;
            }

            $pages = $responseData['query']['pages'];
        } catch (Exception $e) {
            $this->logError('Error while retrieving metadata from Wikimedia Commons for '.$this->poiContext($poi).' ('.$wikimediaCommonsTitle.'). Error: '.$e->getMessage());
            array_push($this->errorPois, $poi);

            return;
        }

        if (empty($pages)) {
            $this->logError('No pages data available for '.$this->poiContext($poi));
            array_push($this->errorPois, $poi);

            return;
        }

        foreach ($pages as $page) {
            if (! isset($page['imageinfo'][0])) {
                $this->logError('No imageinfo available for page in '.$this->poiContext($poi));

                continue;
            }

            $imageUrl = $page['imageinfo'][0]['url'];
            $currentFeatureImage = $poi->featureImage;

            if ($currentFeatureImage && ! $this->shouldUpdateFeatureImage($currentFeatureImage, $page)) {
                $this->logInfo('[is up to date] Feature image for '.$this->poiContext($poi).'.');

                continue;
            }

            if ($this->dryRun) {
                $this->logInfo('[dry-run] Feature image for '.$this->poiContext($poi).' would be updated - current: '.($currentFeatureImage ? rawurldecode(basename($currentFeatureImage->url)) : '(none)').' -> new: '.$page['title']);

                continue;
            }

            $this->logInfo('[updating] Feature image for '.$this->poiContext($poi));

            try {
                $imageResponse = Http::withHeaders([
                    'User-Agent' => config('geohub.wikimedia_user_agent'),
                ])->timeout(30)->withOptions(['connect_timeout' => 10])->get($imageUrl);

                if (! $imageResponse->successful() || empty($imageResponse->body())) {
                    $this->logError('Error downloading image from Wikimedia Commons for '.$this->poiContext($poi).' ('.$imageUrl.'). HTTP status: '.$imageResponse->status());
                    array_push($this->errorPois, $poi);

                    continue;
                }

                $ec_storage_name = config('geohub.ec_media_storage_name');
                $media_path = 'ec_media/'.$page['title'];
                Storage::disk($ec_storage_name)->put($media_path, $imageResponse->body());
                $this->logChannelOnly('info', 'Updating EC Media for '.$this->poiContext($poi).'.');

                if ($currentFeatureImage) {
                    $currentFeatureImage->geometry = $this->getPoiGeometryWkt($poi);
                    $currentFeatureImage->url = Storage::disk($ec_storage_name)->url($media_path);
                    $currentFeatureImage->save();
                    $currentFeatureImage->updateDataChain($currentFeatureImage);
                } else {
                    $ec_media = EcMedia::create([
                        'user_id' => self::COMMAND_MEDIA_USER_ID,
                        'name' => $poi->name,
                        'geometry' => $this->getPoiGeometryWkt($poi),
                        'url' => '',
                        'description' => '',
                    ]);
                    $ec_media->url = Storage::disk($ec_storage_name)->url($media_path);
                    $ec_media->save();
                    $poi->featureImage()->associate($ec_media);
                }

                if ($poi->ecMedia()->count() < 1 && $poi->feature_image) {
                    $this->logChannelOnly('info', 'Syncing ecMedia pivot for '.$this->poiContext($poi).'.');
                    $poi->ecMedia()->sync($poi->featureImage);
                }
            } catch (Exception $e) {
                $this->logError('Error updating EcMedia for '.$this->poiContext($poi).': '.$e->getMessage());
                array_push($this->errorPois, $poi);
            }
        }
    }

    private function shouldUpdateFeatureImage(EcMedia $currentFeatureImage, array $page): bool
    {
        if (empty($currentFeatureImage->url)) {
            return true;
        }

        $currentFilename = rawurldecode(basename($currentFeatureImage->url));
        $newFilename = rawurldecode($page['title']);

        if ($currentFilename !== $newFilename) {
            return true;
        }

        $imageUpdatedAt = new \DateTime($page['imageinfo'][0]['timestamp']);

        return new \DateTime($currentFeatureImage->updated_at) < $imageUpdatedAt;
    }

    private function getPoiGeometryWkt(EcPoi $poi): string
    {
        return DB::select('SELECT ST_AsText(geometry) AS wkt FROM ec_pois WHERE id = ?', [$poi->id])[0]->wkt;
    }
}
