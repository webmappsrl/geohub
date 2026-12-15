> Ticket: oc:9087
> Stato: seguito con una divergenza sul Task 4, un test in più (commit raggruppati in uno, vedi notes.md) · approvato il 2026-12-15

# Piano — Foto doppie nella galleria dei POI con foto da Wikimedia

Repo: solo `geohub` (nessun submodule). Branch: `feature/oc-9087-foto-doppie-galleria-poi-wikimedia`.

I test girano nel container PHP sul database locale, con `DatabaseTransactions` e lo storage
finto già impostato in `setUp()` di `UpdatePOIFromOsmTest`:

```bash
docker exec php_geohub php artisan test --filter UpdatePOIFromOsmTest
docker exec php_geohub php artisan test --filter ScheduleAlignGalleryTest
```

Nessun commit durante l'esecuzione: le righe «Commit» sono il messaggio da usare alla chiusura.

---

## Task 1 — Impostazioni per accendere il riallineamento

Realizza [R12](overview.md#r12).

- `config/geohub.php`: due chiavi nuove, spente di default.

  ```php
  'align_gallery_caiparma' => env('ALIGN_GALLERY_CAIPARMA', false),
  'align_gallery_caipontedera' => env('ALIGN_GALLERY_CAIPONTEDERA', false),
  ```

- `.env.example`: le due variabili, a `false`, con un commento che rimanda a oc:9087 e al
  `--dry-run` da lanciare prima di accenderle.

Commit: `feat(oc:9087): impostazioni per accendere --align-gallery per CAI Parma e Pontedera`

## Task 2 — Scheduler

Realizza [R12](overview.md#r12).

In `app/Console/Kernel.php` le due righe di `update_pois_from_osm` aggiungono l'opzione solo se
l'impostazione è attiva; con l'impostazione spenta la stringa del comando resta identica a oggi.

```php
$caiParmaOptions = config('geohub.align_gallery_caiparma') ? ' --align-gallery' : '';
$schedule->command('geohub:update_pois_from_osm caiparma@webmapp.it'.$caiParmaOptions)->dailyAt('20:15');
// idem per caipontedera@webmapp.it alle 18:15
```

Test nuovo `tests/Feature/ScheduleAlignGalleryTest.php`: con `config([...])` imposta il valore,
costruisce uno `Schedule` nuovo, chiama `Kernel::schedule()` via reflection e legge
`$event->command` degli eventi.

- `test_schedule_lines_are_unchanged_when_settings_are_off`: le due righe non contengono
  `--align-gallery` e finiscono con l'email.
- `test_schedule_passes_align_gallery_only_for_enabled_client`: con solo CAI Parma acceso,
  l'opzione c'è sulla riga di CAI Parma e non su quella di Pontedera.

Commit: `feat(oc:9087): lo scheduler passa --align-gallery se l'impostazione del cliente è attiva`

## Task 3 — Opzione `--align-gallery` nel comando

Realizza [R1](overview.md#r1)–[R10](overview.md#r10). File:
`app/Console/Commands/UpdatePOIFromOsm.php`.

1. **Firma:** aggiungere
   `{--align-gallery : detach from the gallery the Wikimedia-origin media that are not the feature image}`.
   Proprietà `$alignGallery` letta in `handle()` come `$dryRun`.

2. **Contatori** per i totali di [R8](overview.md#r8) e [R9](overview.md#r9):
   `$alignedPoisCount`, `$detachedMediaCount`. In `handle()`, prima di `Finished.`, se
   `$alignGallery` è attivo, una riga di log:
   `[align-gallery] POIs: <n>, media detached: <m>` (con prefisso `[dry-run]` in dry-run, e
   «would be detached»).

3. **Dove si chiama.** In `updatePoiData()`, dopo che i dati da OSM sono arrivati:
   - calcolare una volta `$hasWikimediaTag` (oggi è l'`if` attorno a
     `updateFeatureImageFromWikimedia`);
   - chiamare `alignGalleryIfRequested($poi, $hasWikimediaTag)` **in fondo** al metodo, dopo il
     `$poi->save()`, e **anche** nel `catch` dell'aggiornamento degli attributi, prima del
     `return`. Così il riallineamento avviene quando la foto è «is up to date»
     ([R4](overview.md#r4)) e quando l'aggiornamento da Wikimedia fallisce
     ([R10](overview.md#r10)), che oggi esce con `return`/`continue` dentro
     `updateFeatureImageFromWikimedia` e torna comunque in `updatePoiData`;
   - i due `return` del fetch OSM restano prima della chiamata: un POI senza dati da OSM si salta
     ([R10](overview.md#r10)).

4. **`alignGalleryIfRequested(EcPoi $poi, bool $hasWikimediaTag): void`**
   - esce se `! $this->alignGallery` ([R7](overview.md#r7)) o `! $hasWikimediaTag`
     ([R1](overview.md#r1));
   - la foto principale è `$poi->getRawOriginal('feature_image')`, cioè quella salvata nel
     database: nel `catch` degli attributi il POI non è stato salvato, e una foto associata solo in
     memoria non va usata. Se è vuota, esce ([R6](overview.md#r6));
   - trova i media in galleria da staccare: `$poi->ecMedia()` con `id` diverso dalla principale e
     `isWikimediaOriginMedia()` vero ([R1](overview.md#r1), [R2](overview.md#r2));
   - in dry-run: per ognuno log `[dry-run][align-gallery] <poiContext> would detach media:<id> <url>`,
     e se la principale non è in galleria `… would attach feature image media:<id>`; nessuna
     scrittura ([R8](overview.md#r8));
   - nel lancio vero: `$poi->ecMedia()->detach($ids)` — solo la riga della pivot, il record e il
     file restano ([R5](overview.md#r5)) — e per ognuno log
     `[align-gallery] <poiContext> detached media:<id> <url>` ([R9](overview.md#r9)); poi, se la
     principale non è in galleria, `$poi->ecMedia()->attach($featureImageId)`
     ([R3](overview.md#r3));
   - aggiorna i contatori;
   - tutto dentro un `try/catch (Throwable)` che logga l'errore e mette il POI in `errorPois`,
     senza fermare il batch.

5. **`isWikimediaOriginMedia(EcMedia $media): bool`** — il criterio di [R1](overview.md#r1):
   - `out_source_feature_id` non nullo e la feature in `out_source_features` ha provider
     `App\Classes\OutSourceImporter\OutSourceImporterFeatureOSMPoi`;
   - oppure `user_id = 1` e `out_source_feature_id` nullo.

   Per non fare una query per media, i provider si leggono in una query sola per POI
   (`DB::table('out_source_features')->whereIn('id', …)->pluck('provider', 'id')`).

Commit: `feat(oc:9087): opzione --align-gallery in update_pois_from_osm`

## Task 4 — Test del comando

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-4--test-del-comando)

Realizza le righe `Verifica` di [R1](overview.md#r1)–[R10](overview.md#r10). In
`tests/Feature/UpdatePOIFromOsmTest.php`, con gli helper già presenti
(`fakeOsmGeojsonWithWikimediaCommons`, `fakeWikimediaResponses`, `OsmClient::shouldReceive`) e
`--ec_poi_id`. Un helper nuovo crea lo scenario tipico: POI con principale = media della sync
(`out_source_feature_id` su una out source feature `OutSourceImporterFeatureOSMPoi` di tipo
`media`), galleria = principale + record del comando (`user_id = 1`) + una foto caricata a mano
(altro utente, senza out source).

| Test | Requisito |
|---|---|
| `test_align_gallery_detaches_wikimedia_media_other_than_feature_image` — stacca il record del comando e lascia principale e foto a mano; vale sia con URL uguale sia con URL diverso da quello della principale | [R1](overview.md#r1), [R2](overview.md#r2) |
| `test_align_gallery_attaches_feature_image_when_missing_from_gallery` | [R3](overview.md#r3) |
| `test_align_gallery_runs_when_feature_image_is_up_to_date` | [R4](overview.md#r4) |
| `test_align_gallery_keeps_detached_media_records` — il record EcMedia esiste ancora | [R5](overview.md#r5) |
| `test_align_gallery_skips_poi_without_feature_image` | [R6](overview.md#r6) |
| `test_without_align_gallery_gallery_is_untouched` | [R7](overview.md#r7) |
| `test_align_gallery_dry_run_logs_without_writing` — pivot invariata, log con id, URL e totali | [R8](overview.md#r8) |
| `test_align_gallery_logs_detached_media_on_real_run` — riga per media e totali nel canale `update_pois_from_osm` | [R9](overview.md#r9) |
| `test_align_gallery_runs_when_wikimedia_request_fails` — Wikimedia risponde 500 | [R10](overview.md#r10) |
| `test_align_gallery_skips_poi_when_osm_data_is_missing` — `_api_url` vuoto, galleria invariata | [R10](overview.md#r10) |
| `test_align_gallery_ignores_poi_without_wikimedia_commons_tag` | [R1](overview.md#r1) |

Prima di scrivere il codice del Task 3, i test vanno scritti e visti fallire.

Commit: `test(oc:9087): copertura di --align-gallery`

## Task 5 — Verifica finale

- Tutta la classe `UpdatePOIFromOsmTest` e `ScheduleAlignGalleryTest` verdi.
- Lancio a mano sul database locale, solo `--dry-run` e su un solo POI fra gli 84 doppioni del
  DB locale (dati fino al 24/08/2025):
  `docker exec php_geohub php artisan geohub:update_pois_from_osm caiparma@webmapp.it --ec_poi_id=<id> --align-gallery --dry-run`.
  Il log deve elencare il record del comando da staccare. Non si lancia su tutto l'utente: anche
  in `--dry-run` il comando chiama OSM e Wikimedia per ogni POI.
