> Ticket: oc:9087
> Overview approvata il 2026-12-15 · impronta `0aded37bee40a40b4d92046cdb81b8c38725542c`

# Notes — Foto doppie nella galleria dei POI con foto da Wikimedia

## Modifiche ai requisiti

Rispetto alla bozza del 14/12 (commit `7a04d784`, che lo script prende come versione approvata):
i tre requisiti qui sotto sono nati con la riscrittura del 15/12, approvata dal dev prima del
piano. Dopo quell'approvazione nessun requisito è cambiato.

### 2026-12-15 — Log dei media staccati anche nel lancio vero
- **Requisito:** [R9](overview.md#r9)
- **Effetto:** aggiunto
- **Decide:** dev (decisione del 14/12 nella descrizione del ticket, dopo la review in produzione)
- **Perché:** per poter rimettere nella pivot un media staccato per errore serve sapere quale era.
- **Testo nuovo:**
  > Con `--align-gallery` senza `--dry-run` il comando scrive nel log, per ogni media staccato, l'id del POI, l'id del media e il suo URL, più gli stessi totali di [R8](overview.md#r8).

### 2026-12-15 — Riallineamento anche quando Wikimedia fallisce
- **Requisito:** [R10](overview.md#r10)
- **Effetto:** aggiunto
- **Decide:** dev (decisione del 14/12 nella descrizione del ticket)
- **Perché:** la bozza lasciava aperto se saltare il POI; un errore di Wikimedia non deve lasciare
  il doppione per un'altra sera.
- **Scartato:** saltare il POI quando l'aggiornamento della foto fallisce.
- **Testo nuovo:**
  > Il riallineamento avviene anche quando l'aggiornamento della foto da Wikimedia fallisce, usando la foto principale che il POI ha in quel momento. Un POI si salta solo se i dati da OSM non arrivano.

### 2026-12-15 — Attivazione nello scheduler nella stessa PR
- **Requisito:** [R12](overview.md#r12)
- **Effetto:** aggiunto
- **Decide:** dev (decisione del 14/12 nella descrizione del ticket)
- **Perché:** il ticket separato previsto dalla bozza non serve più dopo la correzione del crontab,
  e un secondo merge dello stesso ticket in `develop` non è ammesso. CAI Pontedera entra insieme a
  CAI Parma perché ha lo stesso comando nello scheduler e un doppione (decisione del 14/12); come
  per CAI Parma, la sua impostazione si accende solo dopo il suo `--dry-run`.
- **Scartato:** attivare `--align-gallery` in un ticket separato.
- **Testo nuovo:**
  > Nello scheduler le righe di `update_pois_from_osm` di CAI Parma e di CAI Pontedera passano `--align-gallery` solo se la rispettiva impostazione, in `config/geohub.php` letta dal `.env`, è attiva. Di default sono spente, e con l'impostazione spenta la riga è identica a quella di oggi.

## Divergenze dal piano, task per task

Nessuna.

## Bug trovati

Nessuno.

## Decisioni

### 2026-12-15 — L'overview è stata riscritta prima del piano
- La versione nel commit `7a04d7846` (14/12) era una bozza per la review in produzione del reviewer
  sulla PR #126. Dopo le sue verifiche l'overview è stata riscritta e approvata il 15/12: è
  questa, con l'impronta in testa, la versione approvata. Il controllo dei documenti, che prende
  come riferimento il primo commit contenente l'overview, mostrerà quindi anche le differenze
  dalla bozza del 14/12.
- Decide: dev.

### 2026-12-15 — I doppioni degli altri clienti escono dallo scope
- Il conteggio di 11 POI e 7 sentieri nella descrizione del ticket non è ricostruibile (nessuna
  query, non dice se le copie hanno lo stesso URL), e nessuno di quei clienti ha segnalato il
  problema. Il commento del reviewer riguardava solo CAI Parma.
- Decide: dev.
- Scartato: lancio a mano di `--align-gallery` per gli utenti coinvolti, o una regola in
  `getJson()` che nasconda i record del comando: entrambi senza un dato verificato.

### 2026-12-15 — Niente deduplica per URL in `EcPoi::getJson()`
- Era un requisito della prima stesura del 15/12, tolto prima dell'approvazione. Nello scope rimasto le
  coppie con lo stesso URL esistono solo per CAI Parma e Pontedera, e `--align-gallery` le stacca
  già; la modifica avrebbe cambiato l'API di tutti i clienti.
- Decide: dev.
- Scartato: tenerla come difesa generale, per il costo di una modifica globale senza un caso.

### 2026-12-15 — Nessun salvataggio permanente delle righe staccate
- La challenge segnalava che il log del primo lancio vero dura 14 giorni. Non si aggiunge nulla:
  il criterio stacca solo doppioni (verificato in produzione dal reviewer) e il `--dry-run` si
  controlla prima di accendere l'impostazione, quindi non c'è una foto da chiedere indietro.
- Decide: dev.
- Scartato: salvare il log nel ticket, o una tabella di audit.

### 2026-12-15 — Un solo commit per il codice
- Il piano prevedeva un commit per task; il dev ha chiesto di committare tutto il lavoro in un
  commit solo (`d8914a08`). I task sono stati eseguiti come da piano, test compresi: i test di
  `--align-gallery` sono stati lanciati e visti fallire (11 su 13) prima di scrivere il codice.
- Decide: dev.

### 2026-12-15 — Correzioni dalla review formale
- `COMMAND_MEDIA_USER_ID` usata anche dove il comando crea il media, e il provider scritto come
  `OutSourceImporterFeatureOSMPoi::class`: prima la regola stava in due posti.
- Test nuovo per il ramo `out_source_feature_id` del criterio di [R1](overview.md#r1) e
  [R2](overview.md#r2), che nessun test esercitava.
- Decide: dev, sulle proposte della review.
- Scartato: il riordino dei test e della doppia chiamata ad `alignGalleryIfRequested()`, che
  cambia molto codice senza correggere niente.

### 2026-12-15 — Niente `config:cache` per accendere le impostazioni
- La review ha trovato che il passo «lanciare `php artisan config:cache`» lascerebbe
  la produzione con la config in cache: il deploy lancia `config:cache` e subito `config:clear`, e
  con la cache attiva le chiamate `env()` fuori da `config/` restituiscono null. Tolto dai passi
  in produzione, dal rollback e dalla pagina di conoscenza; il controllo è `php artisan
  schedule:list`.
- Decide: reviewer.

### 2026-12-15 — Nessun tag Orchestrator aggiunto
- Proposto un tag `wikimedia`; il dev ha scelto di non creare nulla.

## Follow-up

- `UpdatePOIFromOsm::shouldUpdateFeatureImage()` confronta il nome del file nell'URL della
  principale con il titolo su Wikimedia. Quando la principale è un record della sync
  (`ec_media/<id>.<ext>`) i nomi non coincidono mai: ogni sera il comando riscarica la foto e
  sovrascrive l'URL del record della sync con `ec_media/<titolo>`, lasciando inutilizzato il file
  della sync. Dedotto dal codice, non visto sui dati di produzione.
- `.env.example` contiene già, da prima di questo lavoro, la variabile `BACKUP_SERVER` con un
  indirizzo e un percorso del server: va contro la regola del `CLAUDE.md` sul repo pubblico. Non
  toccata qui perché fuori scope.
