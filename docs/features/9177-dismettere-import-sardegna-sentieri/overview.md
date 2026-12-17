> Ticket: oc:9177
> Stato: chiusa il 2026-12-17 · approvata il 2026-12-17

# Geohub: dismettere l'import di Sardegna Sentieri (app 32)

## Cosa cambia

Geohub non lancia più ogni ora l'import da Sardegna Sentieri. La voce esce dallo scheduler e lo
script che eseguiva resta nel repo come copia, con un blocco in testa che lo ferma prima di
qualsiasi comando.

L'app 32, i suoi POI, le sue tracce e i file già generati restano in Geohub come sono, e da Nova si
possono ancora modificare. Nessun processo pianificato li aggiorna più: dopo una modifica da Nova,
tranne i dati di una traccia che si pubblicano da soli al salvataggio, i file letti dall'app si
rigenerano a mano con le action. Quali lanciare dipende da cosa è cambiato: la procedura è nella
[pagina di conoscenza](../../knowledge/sardegna-sentieri-app-32.md). Per tutte le altre app e le altre
fonti non cambia niente.

## Perché

Sardegna Sentieri è passata alla nuova piattaforma e l'app 32 è in dismissione. Allo scrum del
17/12/2026 il team ha deciso di non cancellarla, nel caso servisse ancora, e di spegnere l'import
per alleggerire Geohub.

Il sito è ancora attivo, ma gli indirizzi da cui l'import leggeva le liste non esistono più e
rispondono 404. I due comandi di import andavano in errore, ma lo script proseguiva e rigenerava ogni
ora i file della 32, anche quando non era cambiato niente.

C'è anche un rischio per i dati da conservare: se quegli indirizzi rispondessero con un JSON che non
contiene gli ID già importati, per esempio una lista vuota o un messaggio di errore, l'import
cancellerebbe tutti i POI e le tracce importati della 32.

## Punto di partenza

- `app/Console/Kernel.php` › `schedule()`: la voce «Sardegna Sentieri ogni ora» lancia
  `scripts/sardegna_sentieri_import_sync_updated_at.sh` con `->hourly()`. È l'unica voce che
  riguarda la 32.
- `scripts/sardegna_sentieri_import_sync_updated_at.sh`: due import
  (`geohub:out_source_importer_updated_at`), quattro sync
  (`geohub:sync-ec-from-out-source-updated-at`), `geohub:index-tracks 32 --no-elastic` e
  `pbf:generate 32 --no_pbf_layer`. Non lo chiama nient'altro nel repo.
- `app/Console/Commands/OutSourceImporterUpdatedAtCommand.php` › `importerSentieriSardegna()`:
  cancella gli `EcPoi`, gli `EcTrack` e gli `OutSourceFeature` dell'endpoint che non trova nella
  risposta della fonte; con una lista vuota li cancella tutti.
- `app/Console/Commands/EcTrackIndexCommand.php` › `appIndex()`: con `--no-elastic` riscrive i file
  dei POI e del config, che le API servono al posto dei dati nel database. Il salvataggio di un POI
  o dell'app da Nova non li riscrive: per la 32 lo faceva solo lo script orario.
- Precedente: il commit `3a34df80` ha tolto dallo scheduler la voce di OSM2CAI e ha lasciato il suo
  script nel repo, senza nessun blocco.

## Requisiti

- <a id="r1"></a>**R1** — Lo scheduler non contiene più nessuna voce che lancia l'import di
  Sardegna Sentieri; tutte le altre voci restano identiche, per comando e per orario.
  - Verifica: a mano — agente, 2026-12-17: `php artisan schedule:list` prima e dopo la modifica; da 14
    voci a 13, manca solo quella di Sardegna Sentieri
- <a id="r2"></a>**R2** — `scripts/sardegna_sentieri_import_sync_updated_at.sh` resta nel repo con
  tutti i suoi comandi, ma chi lo lancia legge che l'import è dismesso e ottiene exit code 1, senza
  che parta nessun comando. Non c'è un'opzione da riga di comando per aggirare il blocco.
  - Verifica: a mano — agente, 2026-12-17: script lanciato con un `php` finto nel `PATH`; stampa il
    messaggio, esce con 1 e non chiama mai `php`, mentre la versione precedente lo chiamava 8 volte
- <a id="r3"></a>**R3** — Il file dello script spiega perché è bloccato, cosa serve per riattivarlo
  (togliere il blocco e rimettere la voce nello scheduler) e avverte che una risposta della fonte
  senza gli ID già importati cancellerebbe i POI e le tracce della 32.
  - Verifica: [sardegna_sentieri_import_sync_updated_at.sh](../../../scripts/sardegna_sentieri_import_sync_updated_at.sh) › `ATTENZIONE`
- <a id="r4"></a>**R4** — I comandi artisan, Nova, l'app 32 con i suoi dati e gli import di tutte le
  altre fonti non vengono modificati.
  - Verifica: a mano — agente, 2026-12-17: `git diff --stat origin/develop`; fra i file di codice
    cambiano solo `Kernel.php` e lo script

## Rischi

- **L'import resta attivo fino al deploy.** Finché il nuovo `Kernel.php` non è in produzione, ogni
  ora resta possibile la cancellazione dei dati importati. Si riduce portando il lavoro in produzione
  il 17/12/2026, appena chiusa la PR. Nel caso, si recupera dal dump giornaliero del database
  (`geohub:dump_db`).
- **Le modifiche da Nova sulla 32 non si pubblicano più da sole.** Chi corregge un POI o le
  impostazioni e non lancia la action vede ancora il dato vecchio nell'app. Si accetta: è già così
  per le app che non hanno una voce nello scheduler, e la procedura è nella
  [pagina di conoscenza](../../knowledge/sardegna-sentieri-app-32.md).
- **Il controllo in produzione arriva dopo il merge.** Allo scoccare dell'ora successiva al deploy,
  nel log dell'import non devono comparire nuove righe, e `schedule:list` non deve più mostrare la
  voce. L'esito si scrive nel ticket, non in questo documento, per non aprire una seconda PR.

## Out of scope

- Cancellare l'app 32, i suoi dati o i suoi file.
- Bloccare o togliere i singoli comandi artisan dell'import: dopo questo lavoro nessun processo
  automatico li lancia sulla 32, e il team non li lancia a mano.
- Cambiare il comportamento con la lista vuota in `OutSourceImporterUpdatedAtCommand`. Riguarda
  anche `importerOSMPoi()`, usato ogni giorno per CAI Parma: va valutato in un ticket a parte.
- Bloccare lo script di OSM2CAI.

## Moduli toccati

- `app/Console/Kernel.php`
- `scripts/sardegna_sentieri_import_sync_updated_at.sh`
- `docs/features/9177-dismettere-import-sardegna-sentieri/`
- `docs/knowledge/sardegna-sentieri-app-32.md`
- `CLAUDE.md`
