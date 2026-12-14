> Ticket: oc:9087
> Stato: approvata il 2026-12-14

# Foto doppie nella galleria dei POI CAI Parma con foto da Wikimedia

## Cosa cambia

`geohub:update_pois_from_osm` riceve un'opzione `--align-gallery`. Con l'opzione, per ogni POI che
su OSM ha il tag `wikimedia_commons`, il comando toglie dalla galleria i media nati dai job di
Wikimedia che non sono la foto principale, e si assicura che la foto principale sia in galleria.
Le altre foto della galleria restano dove sono. Senza l'opzione il comando si comporta come prima:
questo ticket porta in produzione il codice spento, e l'opzione si attiva nello scheduler, per CAI
Parma, in un ticket separato, dopo la verifica in produzione.

Con `--dry-run` il comando non scrive nulla ed elenca, POI per POI, i media che toglierebbe: è il
controllo da fare in produzione prima del primo lancio vero.

## Perché

CAI Parma segnala cartelli che sul sito mostrano la stessa foto due volte, anche se su Wikimedia ce
n'è una sola (P036, poi A002, P003, P055). Il 9/12 avevamo risposto che il problema si era risolto
con l'aggiornamento notturno; l'11/12 il cliente ha segnalato altri casi.

Quello che è verificato, e dove:

- **Nel codice:** l'API scarta i doppioni della galleria solo per id del record, e nessun job toglie
  mai una foto dalla galleria (vedi «Punto di partenza»).
- **Nel DB locale** (dump con dati fino al 24/08/2025, non produzione): 84 POI OSM di CAI Parma hanno
  in galleria un media diverso dalla foto principale. In tutti gli 84 i due record hanno lo stesso
  URL e sono stati creati da `update_pois_from_osm` (`user_id = 1`) a uno o due secondi di distanza.
  Per gli stessi POI la coppia si ripete in molte sere fra maggio e agosto 2025.

Quello che **non** è verificato: i casi segnalati e i numeri di produzione (468 cartelli con la
stessa foto due volte, 4 con la vecchia più la nuova) vengono da un controllo veloce di un collega,
e nessuno ha guardato la produzione. Le cause dei doppioni sono dedotte dai dati locali (vedi
«Rischi»).

## Punto di partenza

- `app/Models/EcPoi.php` › `getJson()`: toglie dalla galleria il media con lo stesso id della foto
  principale e la mette in testa. Due record diversi con lo stesso file passano entrambi.
- `app/Console/Commands/UpdatePOIFromOsm.php` › `updateFeatureImageFromWikimedia()`: se il POI non
  ha foto principale crea un EcMedia nuovo con `user_id = 1`; se ce l'ha e il file è cambiato
  aggiorna l'URL sullo stesso record; se è aggiornata esce con `continue` («is up to date»). La
  galleria la tocca solo quando è vuota (`ecMedia()->count() < 1`).
- `app/Console/Commands/CopyFeatureToGalleryCommand.php` (`geohub:feature_to_gallery`, alle 20:55
  per `poi 20703`, cioè CAI Parma): copia la foto principale in galleria solo se la galleria è
  vuota. Lavora su tutti i POI di CAI Parma, anche quelli senza `osmid`.
- `UpdatePOIFromOsm::handle()` elabora solo i POI con `osmid`. Le foto di galleria arrivate
  dall'import WordPress (`OutSourceImporterFeatureWP`, 2058 media nel DB locale) stanno tutte su
  POI senza `osmid`.
- `app/Console/Kernel.php`: `update_pois_from_osm` gira alle 20:15 per CAI Parma e alle 18:15 per
  CAI Pontedera, senza nessun blocco contro le esecuzioni sovrapposte.

## Requisiti

- <a id="r1"></a>**R1** — Con `--align-gallery`, al termine dell'elaborazione di un POI che su OSM ha `wikimedia_commons` e che ha una foto principale, la galleria non contiene media di origine Wikimedia diversi dalla foto principale. Un media è di origine Wikimedia se il suo `out_source_feature_id` punta a una feature con provider `OutSourceImporterFeatureOSMPoi`, oppure se ha `user_id = 1` e nessun `out_source_feature_id`.
- <a id="r2"></a>**R2** — I media in galleria che non sono di origine Wikimedia, nel senso di [R1](#r1), restano in galleria.
- <a id="r3"></a>**R3** — Dopo il riallineamento la foto principale è in galleria.
- <a id="r4"></a>**R4** — Il riallineamento avviene anche quando la foto principale non cambia («is up to date»).
- <a id="r5"></a>**R5** — I media tolti sono solo staccati dalla galleria (riga di `ec_media_ec_poi`): il record EcMedia e il file restano.
- <a id="r6"></a>**R6** — Un POI senza foto principale non viene riallineato: la sua galleria resta com'è.
- <a id="r7"></a>**R7** — Senza `--align-gallery` il comando si comporta come prima di questo lavoro.
- <a id="r8"></a>**R8** — Con `--align-gallery --dry-run` il comando non scrive nulla e scrive nel log, per ogni POI, gli id e gli URL dei media che toglierebbe, più il totale dei POI e dei media coinvolti.

## Rischi

- **Il criterio di [R1](#r1) è ricavato da dati locali del 2025.** In produzione possono esistere
  media che rispondono al criterio ma non sono doppioni, per esempio una foto caricata a mano da un
  admin con id 1. Mitigazione: prima del primo lancio vero in produzione si lancia
  `update_pois_from_osm caiparma@webmapp.it --align-gallery --dry-run` e si controlla l'elenco con
  i casi segnalati (P036, A002, P003, P055). Solo se torna si lancia senza `--dry-run`. I media tolti
  restano nel database ([R5](#r5)), quindi un errore si corregge rimettendo le righe nella pivot.
- **I doppioni continuano a nascere.** Il fix li toglie dalla galleria, ma il comando continua a
  creare un record nuovo ogni volta che trova un POI senza foto principale. Nel DB locale succede in
  coppia, e la coppia si ripete per gli stessi POI in molte sere. Due cause, entrambe **dedotte e non
  viste in produzione**:
  - *Due esecuzioni in parallelo dello stesso comando*: i due record di una coppia nascono a uno o
    due secondi di distanza, e gli id si alternano fra POI diversi.
  - *Qualcosa svuota periodicamente `feature_image`*: il comando crea un record solo quando la foto
    principale manca, e per gli stessi POI succede molte volte. Chi la svuota non è stato trovato.

  Come intervenire si decide dopo il controllo in produzione: vedi il punto 1 di «Da verificare in
  produzione».
- **Il riallineamento dipende dal tag su OSM.** Un POI da cui viene tolto `wikimedia_commons` non
  viene più riallineato, e i suoi doppioni restano.

### Da verificare in produzione prima di attivare `--align-gallery`

Tutti i punti qui sotto vengono dal codice, da un DB locale con dati fino al 24/08/2025 o dalla
challenge. **Nessuno è stato visto in produzione.** Chi rivede questa overview li controlla lì, e da
quello che trova si decide come intervenire. L'attivazione di `--align-gallery` nello scheduler sta
nel ticket separato e arriva solo dopo questa verifica. Per ogni punto: cosa è un fatto, cosa è
dedotto, cosa guardare.

1. **Le due esecuzioni in parallelo.**
   - Fatto (DB locale): coppie di record `user_id = 1` con lo stesso file, create a 1–2 secondi di
     distanza, per gli stessi POI in molte sere fra maggio e agosto 2025.
   - Dedotto: che nascano da due esecuzioni di `update_pois_from_osm` in parallelo. Non sono escluse
     altre spiegazioni, per esempio un solo processo che passa due volte sullo stesso POI.
   - Guardare: cron e scheduler di produzione, cioè quante volte e da dove parte il comando alle
     20:15, e il log del canale `update_pois_from_osm` di una sera.
   - Conseguenza, dedotta: se il parallelo c'è, il riallineamento può non bastare. La foto principale
     viene collegata in memoria (`UpdatePOIFromOsm.php`, `associate`) e salvata più tardi
     (`$poi->save()` in `updatePoiData`), quindi due esecuzioni possono lasciare foto principale e
     galleria su due record diversi con lo stesso file. In quel caso il fix va insieme a un blocco,
     scelto fra:
     1. nessun blocco in questo ticket: blocco e indagine vanno tutti nel ticket separato;
     2. `withoutOverlapping()` sulla riga dello scheduler: una riga, efficace solo se le due
        esecuzioni partono dalla stessa macchina, perché il blocco sta nella cache (di default su
        file);
     3. advisory lock di Postgres nel comando (`pg_try_advisory_lock`): efficace ovunque, perché le
        due esecuzioni condividono il database, e anche per i lanci a mano; qualche riga e un test.
2. **Chi svuota `feature_image`.**
   - Dedotto (codice e DB locale): il comando crea un record solo quando la foto principale manca,
     e per gli stessi POI succede molte volte. Chi la svuota non è stato trovato.
   - Guardare: la storia della foto principale di un POI dei casi segnalati (P036, A002, P003, P055).
3. **I casi e i numeri del collega.**
   - Non verificato: P036 (nuova più vecchia dall'1/12), A002 e P003 (stessa foto due volte), P055
     (v2 dal 10/12 più la vecchia), 468 cartelli con la stessa foto due volte, 4 con la vecchia più
     la nuova.
   - Guardare: le gallerie di quei POI in produzione, e l'elenco del `--align-gallery --dry-run`
     confrontato con quei numeri.
4. **Foto legittime prese dal criterio di [R1](#r1).**
   - Fatto (codice): un media caricato da Nova senza autore prende l'utente emulato
     (`EcMedia::booted`, evento `creating`), quindi una foto caricata da un admin con id 1 è identica
     a un record del comando.
   - Fatto (DB locale): nessun caso. Tutti gli 84 media `user_id = 1` in galleria diversi dalla foto
     principale hanno il suo stesso URL.
   - Guardare: nel `--dry-run`, media da staccare con un URL diverso da quello della foto principale.
     Se ci sono, vanno controllati uno per uno prima del lancio vero.
5. **Le pagine dei sentieri.**
   - Fatto (codice): il JSON di una traccia contiene i POI collegati con la loro galleria
     (`EcTrack::getJson`, `related_pois`), e staccare righe dalla pivot non scatena eventi, quindi il
     JSON della traccia non si rigenera.
   - Dedotto, non provato: dopo il fix una pagina di sentiero può mostrare ancora il doppione.
   - Guardare: dopo il primo lancio vero, la pagina di un sentiero che passa da uno dei cartelli
     segnalati, oltre alla pagina del cartello.
6. **Il ritorno indietro.**
   - Fatto (overview): [R8](#r8) chiede il log dei media da staccare solo in `--dry-run`. Nel lancio
     vero non è previsto, quindi rimettere le righe nella pivot richiede di sapere quali erano.
   - Da decidere nel piano: registrare anche nel lancio vero id del POI, id e URL dei media staccati.
   - Nota: finché l'opzione resta nello scheduler, una riga rimessa a mano viene staccata di nuovo la
     sera dopo. Per tornare indietro prima si toglie l'opzione dallo scheduler, e serve un deploy.
7. **Dove si riallinea rispetto agli errori.**
   - Fatto (codice): `updateFeatureImageFromWikimedia` ha diverse uscite anticipate (`return` per
     risposte non valide di Wikimedia, `continue` per download falliti). Il fetch da OSM può fallire
     prima ancora.
   - Da decidere nel piano: il riallineamento usa la foto principale che il POI ha in quel momento,
     anche se l'aggiornamento da Wikimedia è fallito, oppure salta il POI.
8. **Lo stesso file per più record.**
   - Fatto (codice): tutti i record creati dal comando per lo stesso POI puntano allo stesso path
     `ec_media/<titolo>`, sovrascritto a ogni giro.
   - Conseguenza per un lavoro futuro: una pulizia degli orfani che cancellasse anche i file
     romperebbe la foto principale in uso. Va scritto nella pagina di conoscenza.

## Out of scope

- In un ticket separato, che parte dalla verifica in produzione descritta nei Rischi: attivare
  `--align-gallery` nella riga di CAI Parma dello scheduler, scegliere e mettere il blocco contro le
  esecuzioni in parallelo, trovare chi svuota `feature_image` e perché. In questo ticket
  `app/Console/Kernel.php` non si tocca, perché un secondo merge dello stesso ticket in `develop`
  non è ammesso.
- Cancellare i record EcMedia orfani e i loro file, compresi quelli già creati da maggio 2025.
- Applicare il riallineamento a CAI Pontedera: si decide dopo aver guardato il suo `--dry-run`.
- Cosa fare dei POI da cui viene tolto `wikimedia_commons`.
- La risposta al cliente: si scrive solo quando il fix è in produzione e i casi segnalati sono
  stati controllati sul sito.

## Moduli toccati

- `app/Console/Commands/UpdatePOIFromOsm.php`
- `tests/Feature/UpdatePOIFromOsmTest.php`
- `docs/knowledge/import-poi-osm-servizi-esterni.md`
