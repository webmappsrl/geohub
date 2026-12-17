> Ticket: oc:9177
> Stato: seguito, con 1 divergenza annotata in notes.md

# Piano — Dismettere l'import di Sardegna Sentieri (app 32)

> **Per chi esegue:** si usa `superpowers:executing-plans`, nella sessione principale. I passi hanno
> una casella (`- [ ]`) per segnare l'avanzamento.

**Obiettivo:** nessun processo automatico lancia più l'import di Sardegna Sentieri, e lo script resta
nel repo senza poter partire.

**Approccio:** si toglie una voce da `Kernel::schedule()` e si mette un blocco fisso in testa allo
script. Nessun comando artisan, nessuna classe e nessuna configurazione cambia.

**Spec:** [overview.md](overview.md)

## Vincoli

- Si modificano solo `app/Console/Kernel.php` e
  `scripts/sardegna_sentieri_import_sync_updated_at.sh`, più i documenti: è [R4](overview.md#r4).
- Nessun test automatico: verifiche a mano, scelta del dev.
- Nessun commit durante l'esecuzione: il primo lo fa il dev dopo aver letto il diff.
- Le prove in locale non devono lanciare nessun comando di import, sync, index o PBF.

## Punti da controllare

- Le altre voci dello scheduler cambiano per errore: si confronta l'elenco prima e dopo.
- Il blocco sta dopo il primo comando, e qualcosa parte lo stesso: si prova lo script con un `php`
  finto, che segnala ogni chiamata senza eseguirla.

### Task 1: togliere la voce dallo scheduler

Realizza [R1](overview.md#r1).

**File:** modifica `app/Console/Kernel.php:35-36`

- [x] **Passo 1: salvare l'elenco di partenza**

  ```bash
  TELESCOPE_ENABLED=false CACHE_DRIVER=array php artisan schedule:list --no-ansi \
    | awk -F'|' 'NF>3 {print $2 "|" $3}' > "$TMPDIR/schedule-before.txt"
  ```

  Atteso: 14 voci più l'intestazione, fra cui `sardegna_sentieri_import_sync_updated_at.sh`. Le due
  variabili evitano che Telescope cerchi Redis, così il comando gira anche con Docker spento.

- [x] **Passo 2: togliere il commento `// Sardegna Sentieri ogni ora` e la riga
  `$schedule->exec(...)->hourly();` che lo segue**

  L'intestazione «SUB DAYLY Script» resta senza voci: si toglie anche quella, perché non introduce
  più niente.

- [x] **Passo 3: confrontare**

  Si rilancia il comando del passo 1 verso `schedule-after.txt`, poi
  `diff -b schedule-before.txt schedule-after.txt`.

  Atteso: una sola riga di differenza, quella di Sardegna Sentieri. Le altre 13 voci sono identiche
  per comando e per orario.

### Task 2: bloccare lo script

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-bloccare-lo-script)

Realizza [R2](overview.md#r2) e [R3](overview.md#r3).

**File:** modifica `scripts/sardegna_sentieri_import_sync_updated_at.sh:1`

- [x] **Passo 1: inserire il blocco subito dopo `#!/bin/bash`, prima di `cd`**

  ```bash
  # oc:9177: import dismesso, la fonte www.sardegnasentieri.it non esiste più.
  # Lo script resta come copia. Per riattivarlo bisogna togliere queste righe e
  # rimettere la voce in app/Console/Kernel.php.
  # ATTENZIONE: se la fonte risponde con un JSON senza gli ID già importati (anche
  # una lista vuota), l'import cancella i POI e le tracce dell'app 32.
  echo "Import Sardegna Sentieri dismesso (oc:9177): script non eseguito." >&2
  exit 1
  ```

  Le righe che seguono restano identiche.

- [x] **Passo 2: provarlo con un `php` finto**

  Si crea in una cartella temporanea un eseguibile `php` che stampa `PHP CHIAMATO`, la si mette in
  testa al `PATH` e si lancia lo script da quella cartella, non dalla root del repo: se il blocco
  fosse sbagliato, non partirebbe comunque nessun comando vero.

  Atteso: il messaggio di import dismesso, exit code `1`, nessun `PHP CHIAMATO`.

### Task 3: controllo finale

- [x] **Passo 1: `git diff --stat origin/develop`**

  Atteso: fra i file di codice, solo i due dei task 1 e 2. È la verifica di
  [R4](overview.md#r4).

- [x] **Passo 2: `php -l app/Console/Kernel.php` e `bash -n` sullo script**

  Atteso: nessun errore di sintassi.

## Dopo l'esecuzione

1. Il dev legge il diff e fa il primo commit:
   `feat(oc:9177): dismesso l'import orario di Sardegna Sentieri`.
2. Chiusura dei documenti, pagina di conoscenza, PR verso `develop` con squash and merge.
3. `develop` in `main` con merge commit, poi deploy in produzione in giornata. Il deploy parte solo
   su richiesta esplicita del dev.
4. In produzione si confronta `schedule:list` prima e dopo il deploy; allo scoccare dell'ora
   successiva si controlla il log dell'import: nessuna riga nuova. L'esito va nel ticket.
