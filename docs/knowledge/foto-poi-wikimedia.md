# Foto dei POI da Wikimedia: chi crea i media e come si tiene pulita la galleria

## Come funziona oggi

Per i POI importati da OSM con il tag `wikimedia_commons` la foto arriva da due strade diverse, e
ognuna crea il proprio EcMedia:

- **la sync delle 18:00 di CAI Parma** (`scripts/cai_parma_osm_poi_updated_at.sh`,
  `SyncEcFromOutSource`): nel passaggio dei media crea un EcMedia con `out_source_feature_id`
  (provider `OutSourceImporterFeatureOSMPoi`) e salva il file in
  `ec_media/<id del media>.<estensione>`; nel passaggio dei POI lo collega come foto principale e
  aggiunge alla galleria i media del tag `image_gallery`, senza staccare quelli che ci sono già.
  Per CAI Pontedera nel repo non c'è uno script di sync schedulato;
- **`geohub:update_pois_from_osm`** (20:15 per CAI Parma, 18:15 per CAI Pontedera): se il POI non
  ha foto principale crea un EcMedia con `user_id = 1` e nessun `out_source_feature_id`, salva il
  file in `ec_media/<titolo Wikimedia>` e lo mette come principale e, se la galleria è vuota, in
  galleria. Se la principale c'è ma il nome del file nel suo URL non è il titolo Wikimedia, o il
  file su Wikimedia è più recente, riscarica la foto e riscrive l'URL della principale con
  `ec_media/<titolo Wikimedia>`.

Quando il comando delle 20:15 trova un POI di CAI Parma ancora senza foto principale, per esempio
perché il tag è stato aggiunto su OSM dopo la sync delle 18:00, crea il suo record e lo mette in
galleria. La sync di un giorno successivo mette come principale il proprio record, e quello del
comando resta in galleria accanto: è il doppione. `EcPoi::getJson()` toglie dalla galleria solo il media con lo stesso id della
principale, quindi il doppione arriva all'API, all'export dell'app e ai `related_pois` delle
tracce.

Con `--align-gallery` il comando, per ogni POI con il tag su OSM e con una foto principale, stacca
dalla galleria i media di origine Wikimedia diversi dalla principale e attacca la principale se
manca. Stacca solo la riga di `ec_media_ec_poi`: record e file restano. Nello scheduler l'opzione
si accende per cliente con `ALIGN_GALLERY_CAIPARMA` e `ALIGN_GALLERY_CAIPONTEDERA` (spente di
default). Basta cambiare il `.env`: il deploy (`scripts/deploy_prod.sh`) lascia la config senza
cache, e lo scheduler rilegge il `.env` a ogni `schedule:run`. Non si lancia `php artisan
config:cache`: con la config in cache Laravel non legge più il `.env`, e le chiamate `env()` fuori
da `config/` (per esempio `UgcMediaController`) restituiscono null fino al deploy successivo. La
riga del cliente si controlla con `php artisan schedule:list`. Prima di accendere l'impostazione
si lancia il comando a mano con `--align-gallery --dry-run` e si guarda l'elenco.

Cosa fa sbagliare chi non lo conosce:

- **Più record, un file solo.** Tutti i record creati dal comando per lo stesso POI puntano allo
  stesso path `ec_media/<titolo>`, sovrascritto a ogni giro. Una pulizia degli EcMedia orfani che
  cancellasse anche i file romperebbe la foto principale in uso.
- **«Origine Wikimedia» si riconosce dall'autore.** Un media con `user_id = 1` e senza out source è
  trattato come record del comando: una foto caricata da Nova dall'utente 1 senza emulare il
  cliente verrebbe staccata ogni sera.
- **Il riallineamento dipende dal tag su OSM.** Se il tag `wikimedia_commons` viene tolto, il POI
  non viene più riallineato e i suoi doppioni restano.
- **Con `--ec_poi_id` l'export dell'app non si rigenera**: il riallineamento di un singolo POI si
  vede sul sito solo dopo il lancio completo successivo.
- **Il comando non ha un blocco contro le esecuzioni in parallelo.** Due esecuzioni insieme creano
  due record per la stessa foto: è successo, e la causa e la correzione sono nel ticket oc:9087.

## Perché così

- **Riallineare la galleria invece di impedire il doppione** (oc:9087): il doppione nasce
  dall'ordine fra la sync e il comando, e cambiarlo tocca anche CAI Pontedera e la sync. Il
  riallineamento notturno lo stacca il giorno in cui la sync ha messo la propria principale.
- **Accensione per cliente da `.env`, spenta di default** (oc:9087): si accende solo dopo aver
  controllato il `--dry-run` sui dati di produzione, e si spegne senza deploy.
- **Staccare senza cancellare** (oc:9087): i record condividono i file, e un distacco sbagliato si
  corregge rimettendo la riga nella pivot; il log del lancio vero dice quali righe sono state
  staccate.

## Come ci siamo arrivati

- **Togliere i doppioni per URL in `EcPoi::getJson()`** (oc:9087, scartato): avrebbe cambiato
  l'API di tutti i clienti, e per CAI Parma e Pontedera non toglieva niente che `--align-gallery`
  non togliesse già.
- **Un blocco nel codice contro le esecuzioni in parallelo** (oc:9087, scartato): la causa delle
  coppie era fuori dal codice, ed è stata corretta dove stava (dettagli nel ticket).
- **«Qualcosa svuota `feature_image`»** (oc:9087, superato): era l'ipotesi della prima analisi,
  smentita dalle verifiche in produzione del 14/12 (nel ticket); la principale cambia perché la
  sync mette la propria.
