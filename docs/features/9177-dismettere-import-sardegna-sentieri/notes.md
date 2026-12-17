> Ticket: oc:9177
> Overview approvata il 2026-12-17 · impronta `1f39a898e363d5328fc16a7dac460e0b0e5d2af3`

# Notes — Dismettere l'import di Sardegna Sentieri (app 32)

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

### Task 2: bloccare lo script

2026-12-17 — Cambia solo il testo del commento nello script. Nel piano diceva che la fonte
www.sardegnasentieri.it non esiste più, ma il sito è ancora attivo: rispondono 404 solo gli indirizzi
dell'import. Con la frase vecchia, chi avesse trovato il sito attivo avrebbe potuto credere superato
il blocco. Trovato dalla review.

## Bug trovati

### 2026-12-17 — La copia dello script nel repo era incompleta
In produzione lo script aveva una riga in più, `geohub:update-tracks-for-pbf 32`, aggiunta a mano e
mai committata. Ora è anche nella copia del repo, sotto il blocco, nella stessa posizione. Al deploy la
modifica locale va scartata prima del `git pull`, che altrimenti si ferma.

## Decisioni

### 2026-12-17 — Lo script resta nel repo con un blocco fisso
- **Decide:** dev
- **Perché:** serve una copia dello script sotto gli occhi di chi la cerca, che però non possa partire.
- **Scartato:** eliminare il file, perché la copia resterebbe solo nella storia di git; un blocco
  aggirabile con `--force`, perché chiunque potrebbe riattivare l'import senza toccare il codice.

### 2026-12-17 — I singoli comandi artisan non si bloccano
- **Decide:** dev
- **Perché:** nessun processo automatico li lancia più sulla 32 e il team non li lancia a mano.
- **Scartato:** un controllo su provider e app 32 dentro dieci comandi: più codice da toccare, in
  comandi usati anche da CAI Parma ed EUMA.

### 2026-12-17 — I file della 32 si rigenerano a mano da Nova
- **Decide:** dev
- **Perché:** sulla 32 non deve girare più niente in automatico.
- **Scartato:** una voce giornaliera `geohub:index-tracks 32 --no-elastic`, come per Parco Maremma e
  FIE: terrebbe aggiornati i file, ma resterebbe un processo automatico sulla 32.

### 2026-12-17 — Nessun test automatico
- **Decide:** dev
- **Perché:** il lavoro va in produzione in giornata e la modifica è piccola.
- **Scartato:** un test sullo scheduler sul modello di `ScheduleAlignGalleryTest`: nessun workflow lo
  lancerebbe da solo.

### 2026-12-17 — Correzioni al testo dell'overview, riportate alla chiusura
- **Decide:** dev, che ha chiesto di risolvere tutti i rilievi della review
- **Perché:** la review ha trovato alcune frasi imprecise. Nessun requisito cambia. L'overview approvata
  non si tocca fino alla chiusura.
- **«Cosa cambia»:** «Generate Pois» non basta per un POI collegato a delle tracce, perché il file di
  ogni traccia ne contiene una copia; «Generate Config» serve anche dopo aver cambiato layer, tipi di
  POI, attività e temi. La procedura completa è nella
  [pagina di conoscenza](../../knowledge/sardegna-sentieri-app-32.md).
- **«Cosa cambia»:** «nessun processo automatico li aggiorna più» non vale per le tracce: il loro
  salvataggio mette ancora in coda Elastic, PBF e file della traccia.
- **«Perché»:** non è la fonte a non esistere più, ma gli indirizzi da cui leggeva l'import.
- **«Perché»:** «rigenera ogni ora i PBF della 32 senza motivo» non è esatto: i PBF cambiano quando
  cambiano le tracce di un layer o il suo ordine. Ora in quel caso si rigenerano a mano.

### 2026-12-17 — Tag del ticket
- Associato il tag `geohub` al ticket.

## Follow-up

- `OutSourceImporterUpdatedAtCommand` › `importerOSMPoi()` cancella i POI di un endpoint se la fonte
  risponde con una lista vuota. Lo usa ogni giorno CAI Parma: da valutare in un ticket a parte.
