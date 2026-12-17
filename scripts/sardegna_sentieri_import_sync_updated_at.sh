#!/bin/bash
# oc:9177: import dismesso. Gli indirizzi da cui leggeva su www.sardegnasentieri.it
# non esistono più (404 al 17/12/2026), anche se il sito è ancora attivo.
# Lo script resta come copia. Per riattivarlo bisogna togliere queste righe e
# rimettere la voce in app/Console/Kernel.php.
# ATTENZIONE: se la fonte risponde con un JSON senza gli ID già importati (anche
# una lista vuota), l'import cancella i POI e le tracce dell'app 32.
echo "Import Sardegna Sentieri dismesso (oc:9177): script non eseguito." >&2
exit 1

cd /root/geohub.webmapp.it

php artisan geohub:out_source_importer_updated_at poi "https://www.sardegnasentieri.it/ss/listpoi/?_format=json" sentierisardegna

php artisan geohub:out_source_importer_updated_at track "https://www.sardegnasentieri.it/ss/list-tracks/?_format=json" sentierisardegna

php artisan geohub:sync-ec-from-out-source-updated-at media sardegnasentieri@webmapp.it --endpoint="https://www.sardegnasentieri.it/ss/listpoi/?_format=json" --provider="OutSourceImporterFeatureSentieriSardegna" --name_format="{name}"

php artisan geohub:sync-ec-from-out-source-updated-at media sardegnasentieri@webmapp.it --endpoint="https://www.sardegnasentieri.it/ss/list-tracks/?_format=json" --provider="OutSourceImporterFeatureSentieriSardegna" --name_format="{name}"

php artisan geohub:sync-ec-from-out-source-updated-at poi sardegnasentieri@webmapp.it --endpoint="https://www.sardegnasentieri.it/ss/listpoi/?_format=json" --provider=OutSourceImporterFeatureSentieriSardegna --name_format="{name}" --theme="sardegnas-pois"

php artisan geohub:sync-ec-from-out-source-updated-at track sardegnasentieri@webmapp.it --endpoint="https://www.sardegnasentieri.it/ss/list-tracks/?_format=json" --provider=OutSourceImporterFeatureSentieriSardegna --name_format="{name}"

php artisan geohub:update-tracks-for-pbf 32

php artisan geohub:index-tracks 32 --no-elastic

php artisan pbf:generate 32 --no_pbf_layer