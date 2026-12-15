> Ticket: oc:9087
> Overview approvata il 2026-12-15 · impronta `0aded37bee40a40b4d92046cdb81b8c38725542c`

# Notes — Foto doppie nella galleria dei POI con foto da Wikimedia

## Modifiche ai requisiti

Nessuna dopo l'approvazione dell'overview.

## Divergenze dal piano, task per task

Nessuna.

## Bug trovati

Nessuno.

## Decisioni

### 2026-12-15 — L'overview è stata riscritta prima del piano
- La versione nel commit `7a04d7846` (14/12) era una bozza per la review in produzione di Rubens
  sulla PR #126. Dopo le sue verifiche l'overview è stata riscritta e approvata il 15/12: è
  questa, con l'impronta in testa, la versione approvata. Il controllo dei documenti, che prende
  come riferimento il primo commit contenente l'overview, mostrerà quindi anche le differenze
  dalla bozza del 14/12.
- Decide: dev.

### 2026-12-15 — I doppioni degli altri clienti escono dallo scope
- Il conteggio di 11 POI e 7 sentieri nella descrizione del ticket non è ricostruibile (nessuna
  query, non dice se le copie hanno lo stesso URL), e nessuno di quei clienti ha segnalato il
  problema. Il commento di Rubens riguardava solo CAI Parma.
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
  il criterio stacca solo doppioni (verificato in produzione da Rubens) e il `--dry-run` si
  controlla prima di accendere l'impostazione, quindi non c'è una foto da chiedere indietro.
- Decide: dev.
- Scartato: salvare il log nel ticket, o una tabella di audit.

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
