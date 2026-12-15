> Ticket: oc:9087
> Stato: chiusa il 2026-12-15 · approvata il 2026-12-15 (riscritta dopo le verifiche in produzione del 14/12)

# Foto doppie nella galleria dei POI con foto da Wikimedia

## Cosa cambia

`geohub:update_pois_from_osm` riceve un'opzione `--align-gallery`. Con l'opzione, per ogni POI
che su OSM ha il tag `wikimedia_commons`, il comando toglie dalla galleria i media di origine
Wikimedia che non sono la foto principale, e si assicura che la foto principale sia in galleria.
Le altre foto della galleria restano dove sono. Copre sia la stessa foto due volte sia la foto
vecchia rimasta accanto alla nuova, con URL uguali o diversi. Con `--dry-run` non scrive nulla ed
elenca cosa toglierebbe.

Nello scheduler le righe di CAI Parma e di CAI Pontedera passano l'opzione solo se la loro
impostazione è attiva nel `.env`: di default è spenta, e si accende in produzione dopo il
controllo del `--dry-run`.

## Perché

CAI Parma segnala cartelli che sul sito mostrano la stessa foto due volte, anche se su Wikimedia ce
n'è una sola (P036, poi A002, P003, P055). Il 9/12 avevamo risposto che il problema si era risolto
con l'aggiornamento notturno: non era vero, P036 mostrava la foto nuova più la vecchia dall'1/12.

Le verifiche in produzione del 14/12, in sola lettura (commento di review sulla PR #126), hanno
trovato due cause:

- **Lo scheduler partiva due volte.** Sul server due crontab lanciavano `schedule:run` sulla stessa
  installazione, quindi ogni comando schedulato partiva due volte nello stesso secondo e
  `update_pois_from_osm` creava due record per la stessa foto: 6.643 coppie nel database. Il
  crontab è stato corretto sul server il 14/12; nel repo non c'è niente da cambiare.
- **Il comando crea il suo record prima che arrivi quello della sync.** Alle 20:15
  `update_pois_from_osm` trova un POI senza foto principale, crea un EcMedia e lo mette come
  principale e in galleria. Più tardi la sync delle 18:00 mette come principale il proprio
  record, e quello del comando resta in galleria. Così sono nati 436 doppioni il 03/11/2025,
  quando i POI sono stati ricreati, e quelli del 2026 la sera in cui il cliente ha aggiunto il tag
  su OSM.

Cosa c'era in produzione al 14/12:

- **CAI Parma:** 474 foto in galleria diverse dalla principale, su 473 cartelli. 469 sono copie
  dello stesso file; 5 sono foto vecchie accanto alla nuova (P012, P021, P036, P055, X0165). Sono
  tutte record del comando con file di Wikimedia: il criterio di [R1](#r1) prende esattamente
  queste e nessuna foto caricata a mano.
- **CAI Pontedera:** una foto doppia.
- **Sentieri:** nessun cartello doppio di CAI Parma è collegato a un sentiero.

Il record del comando e quello della sync nascono con URL diversi: il comando salva il file in
`ec_media/<titolo Wikimedia>`, la sync in `ec_media/<id del media>.<estensione>`. Quando la
principale è il record della sync, però, il comando ne riscrive l'URL con
`ec_media/<titolo Wikimedia>` (vedi i Follow-up in [notes.md](notes.md)): la coppia comando + sync
può quindi avere URL diversi o uguali, come le coppie nate dal doppio scheduler. Il criterio di
[R1](#r1) non guarda l'URL e le prende in tutti i casi.

## Punto di partenza

- `app/Models/EcPoi.php` › `getJson()`: prende la galleria ordinata per `rank`, toglie solo il
  media con lo stesso id della foto principale e mette la principale in testa. Due record diversi
  con la stessa foto passano entrambi. In questo lavoro non si tocca.
- `app/Console/Commands/UpdatePOIFromOsm.php`:
  - elabora solo i POI con `osmid`; opzioni `--osmid`, `--ec_poi_id`, `--dry-run`;
  - `updatePoiData()` salta il POI se i dati da OSM non arrivano (`_api_url` vuoto o eccezione);
  - `updateFeatureImageFromWikimedia()`: se il POI non ha foto principale crea un EcMedia con
    `user_id = 1`; se ce l'ha e il file è cambiato aggiorna l'URL sullo stesso record. Ha diverse
    uscite anticipate (risposta di Wikimedia non valida, download fallito, foto «is up to date»).
    La galleria la tocca solo quando è vuota;
  - a fine lancio, fuori da `--dry-run`, rigenera l'export dei POI di tutte le app dell'utente.
- `scripts/cai_parma_osm_poi_updated_at.sh`, lanciato dallo scheduler alle 18:00: la sync
  (`SyncEcFromOutSource`) mette come principale l'EcMedia con `out_source_feature_id`.
- `app/Console/Kernel.php`: `update_pois_from_osm` alle 20:15 per CAI Parma e alle 18:15 per CAI
  Pontedera, senza opzioni. `Kernel.php` non legge oggi nessuna impostazione.
- `config/geohub.php`: impostazioni dell'applicazione lette con `env()`.

## Requisiti

- <a id="r1"></a>**R1** — Con `--align-gallery`, al termine dell'elaborazione di un POI che su OSM ha `wikimedia_commons` e che ha una foto principale, la galleria non contiene media di origine Wikimedia diversi dalla foto principale. Un media è di origine Wikimedia se il suo `out_source_feature_id` punta a una feature con provider `OutSourceImporterFeatureOSMPoi`, oppure se ha `user_id = 1` e nessun `out_source_feature_id`.
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_detaches_wikimedia_media_other_than_feature_image`
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_ignores_poi_without_wikimedia_commons_tag`
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_uses_out_source_provider_to_recognise_wikimedia_media`
- <a id="r2"></a>**R2** — I media in galleria che non sono di origine Wikimedia, nel senso di [R1](#r1), restano in galleria.
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_detaches_wikimedia_media_other_than_feature_image`
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_uses_out_source_provider_to_recognise_wikimedia_media`
- <a id="r3"></a>**R3** — Dopo il riallineamento la foto principale è in galleria.
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_attaches_feature_image_when_missing_from_gallery`
- <a id="r4"></a>**R4** — Il riallineamento avviene anche quando la foto principale non cambia («is up to date»).
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_runs_when_feature_image_is_up_to_date`
- <a id="r5"></a>**R5** — I media tolti sono solo staccati dalla galleria (riga di `ec_media_ec_poi`): il record EcMedia e il file restano.
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_keeps_detached_media_records`
- <a id="r6"></a>**R6** — Un POI senza foto principale non viene riallineato: la sua galleria resta com'è.
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_skips_poi_without_feature_image`
- <a id="r7"></a>**R7** — Senza `--align-gallery` il comando si comporta come prima di questo lavoro.
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_without_align_gallery_gallery_is_untouched`
- <a id="r8"></a>**R8** — Con `--align-gallery --dry-run` il comando non scrive nulla e scrive nel log, per ogni POI, gli id e gli URL dei media che toglierebbe, più il totale dei POI e dei media coinvolti.
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_dry_run_logs_without_writing`
  - Verifica: a mano — Claude nella sessione wm-plan del dev, 2026-12-15: `--align-gallery --dry-run --ec_poi_id=51226` sul DB locale (dump con dati fino al 24/08/2025), un solo POI: elenca il media 84344 da staccare, il totale «POIs: 1, media that would be detached: 1», e la galleria resta invariata. Il confronto con le 474 foto di produzione è il passo 1 dopo il deploy
- <a id="r9"></a>**R9** — Con `--align-gallery` senza `--dry-run` il comando scrive nel log, per ogni media staccato, l'id del POI, l'id del media e il suo URL, più gli stessi totali di [R8](#r8).
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_logs_detached_media_on_real_run`
- <a id="r10"></a>**R10** — Il riallineamento avviene anche quando l'aggiornamento della foto da Wikimedia fallisce, usando la foto principale che il POI ha in quel momento. Un POI si salta solo se i dati da OSM non arrivano.
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_runs_when_wikimedia_request_fails`
  - Verifica: [UpdatePOIFromOsmTest.php](../../../tests/Feature/UpdatePOIFromOsmTest.php) › `test_align_gallery_skips_poi_when_osm_data_is_missing`
- <a id="r12"></a>**R12** — Nello scheduler le righe di `update_pois_from_osm` di CAI Parma e di CAI Pontedera passano `--align-gallery` solo se la rispettiva impostazione, in `config/geohub.php` letta dal `.env`, è attiva. Di default sono spente, e con l'impostazione spenta la riga è identica a quella di oggi.
  - Verifica: [ScheduleAlignGalleryTest.php](../../../tests/Feature/ScheduleAlignGalleryTest.php) › `test_schedule_lines_are_unchanged_when_settings_are_off`
  - Verifica: [ScheduleAlignGalleryTest.php](../../../tests/Feature/ScheduleAlignGalleryTest.php) › `test_schedule_passes_align_gallery_only_for_enabled_client`

## Rischi

- **Il criterio di [R1](#r1) potrebbe prendere una foto buona in futuro.** Al 14/12 in produzione non
  ne prende nessuna, ma una foto caricata da Nova da un admin con id 1 è identica a un record del
  comando (`EcMedia::booted`). Mitigazione: prima di accendere l'impostazione si lancia il
  `--dry-run` e si confronta l'elenco con le 474 foto di CAI Parma e l'unica di Pontedera; ogni
  differenza va capita prima. Un errore dopo si corregge: i media restano nel database
  ([R5](#r5)) e il log del lancio vero ([R9](#r9)) dice quali righe rimettere nella pivot. Il log
  del canale `update_pois_from_osm` si tiene 14 giorni (`config/logging.php`): un errore scoperto
  dopo non si ricostruisce più dal log.
- **I doppioni continuano a nascere.** Il comando crea ancora il suo record prima che arrivi
  quello della sync. Con l'impostazione accesa il record viene staccato alle 20:15 del giorno in
  cui la sync ha messo la propria foto come principale: fino ad allora il doppione si vede, perché
  `getJson()` toglie i doppioni solo per id.
- **Tornare indietro.** Si spegne l'impostazione nel `.env`, senza deploy e senza `php artisan
  config:cache`: vale dal `schedule:run` successivo. Una riga rimessa a mano nella pivot con
  l'impostazione accesa viene staccata di nuovo la sera dopo.
- **Se lo scheduler tornasse a partire due volte**, il comando potrebbe di nuovo creare due record
  e lasciare foto principale e galleria su record diversi con lo stesso file. Non c'è un blocco
  nel codice: la correzione sta sul server ed è registrata nel ticket.
- **Il riallineamento dipende dal tag su OSM.** Un POI da cui viene tolto `wikimedia_commons` non
  viene più riallineato, e i suoi doppioni restano, con URL uguale o diverso: `getJson()` li toglie
  solo per id.
- **Lo stesso file per più record.** Tutti i record creati dal comando per lo stesso POI puntano
  allo stesso path `ec_media/<titolo>`, sovrascritto a ogni giro: una pulizia degli orfani che
  cancellasse anche i file romperebbe la foto principale in uso. Registrato in
  [docs/knowledge/foto-poi-wikimedia.md](../../knowledge/foto-poi-wikimedia.md).

I rischi qui sopra restano aperti dopo il merge: i passi in produzione che li controllano sono
qui sotto e nella descrizione del ticket oc:9087.

### Dopo il merge e il deploy, in produzione

1. Lanciare `--align-gallery --dry-run` per `caiparma@webmapp.it` e per `caipontedera@webmapp.it`
   e confrontare l'elenco con le 474 foto di CAI Parma e l'unica di Pontedera.
2. Accendere le due impostazioni nel `.env`, senza lanciare `php artisan config:cache` (il perché
   è nella [pagina di conoscenza](../../knowledge/foto-poi-wikimedia.md)). Controllare con
   `php artisan schedule:list` che la riga del cliente abbia `--align-gallery`.
3. Il giorno dopo controllare sul sito A002, P003, P036 e P055. L'export dei POI delle app di CAI
   Parma e Pontedera si rigenera da solo a fine lancio del comando.
4. Rispondere al cliente.

## Out of scope

- Impedire al comando di creare il proprio record quando la foto principale arriverà dalla sync:
  il riallineamento notturno lo stacca, e cambiare l'ordine fra i due job tocca anche CAI
  Pontedera e la sync.
- Un blocco nel codice contro le esecuzioni in parallelo: la causa era il doppio crontab, corretto
  sul server.
- Cancellare i record EcMedia orfani e i loro file.
- Cosa fare dei POI da cui viene tolto `wikimedia_commons`.
- Togliere i doppioni per URL in `EcPoi::getJson()`: nello scope rimasto le coppie con lo stesso
  URL esistono solo per CAI Parma e Pontedera, e `--align-gallery` le stacca già; la modifica
  cambierebbe l'API di tutti i clienti senza un caso concreto.
- I doppioni in galleria di altri clienti. La descrizione del ticket conta 11 POI (FIE,
  Sentieri In Tasca, Parco Foreste Casentinesi, Oman, Ville e Giardini Medicei) e 7 sentieri
  collegati, ma il conteggio non è ricostruibile: non c'è la query e non dice se le copie hanno lo
  stesso URL. Nessuno di quei clienti ha segnalato il problema, e non hanno `update_pois_from_osm`
  nello scheduler. Se servirà, un ticket a parte, partendo da una query verificata in produzione.

## Moduli toccati

- `.env.example`
- `app/Console/Commands/UpdatePOIFromOsm.php`
- `app/Console/Kernel.php`
- `config/geohub.php`
- `tests/Feature/ScheduleAlignGalleryTest.php`
- `tests/Feature/UpdatePOIFromOsmTest.php`
- `docs/features/9087-foto-doppie-galleria-poi-wikimedia/` (overview, piano, note)
- `docs/knowledge/foto-poi-wikimedia.md`
- `CLAUDE.md` (riga sotto «Conoscenza»)
