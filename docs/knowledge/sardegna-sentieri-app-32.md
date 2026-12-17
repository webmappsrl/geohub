# Sardegna Sentieri (app 32): import dismesso, modifiche solo da Nova

## Come funziona oggi

L'app 32 è in dismissione: Sardegna Sentieri è passata alla nuova piattaforma. L'app resta in Geohub
con i suoi POI, le sue tracce e i suoi file, ma nessun processo pianificato la importa, la
sincronizza o ne rigenera i file. Nello scheduler (`app/Console/Kernel.php`) non c'è nessuna voce
che la riguarda.

`scripts/sardegna_sentieri_import_sync_updated_at.sh`, che girava ogni ora, resta nel repo come copia:
ha un blocco in testa e, se lo si lancia, stampa un messaggio ed esce con 1 senza eseguire niente.

**Come si pubblica una modifica fatta da Nova.** Le API non servono i dati dal database ma da file
già generati: uno con i POI dell'app, uno con il config e uno per ogni traccia, che contiene anche
una copia dei POI collegati (`related_pois`). Cosa fare dopo aver salvato dipende da cosa è cambiato:

- **un POI:** sull'app 32 si lancia «Generate Pois» (`App::BuildPoisGeojson()`). Se il POI è collegato
  a delle tracce, su ognuna si lancia anche «Enrich Ec Track» (`EcTrack::updateDataChain()`), oppure
  la si risalva: altrimenti dentro la traccia resta il POI vecchio, senza nessun avviso;
- **le impostazioni dell'app, un layer, il tipo di un POI, le attività o i temi di una traccia:**
  sull'app 32 si lancia «Generate Config» (`App::BuildConfJson()`), perché il config contiene i layer
  e le opzioni dei filtri;
- **quali tracce stanno in un layer, o l'ordine dei layer:** oltre a «Generate Config», sull'app 32 si
  lanciano «Generete PBF» (in Nova l'etichetta è scritta così) e «Generate Index» per la ricerca. Le
  vede solo un Admin. Il salvataggio del layer aggiorna solo il collegamento con le tracce nel
  database. «Generate Index» cancella e ricrea l'indice: finché la coda non finisce, la ricerca è
  incompleta. Se la traccia entra nel layer perché le è stato assegnato un tema o un'attività, prima
  si risalva il layer, perché il salvataggio della traccia non la collega a un layer nuovo, e si
  lancia «Generete PBF» quando la coda `layers` ha finito;
- **una traccia:** il salvataggio mette in coda da sé l'aggiornamento di Elastic, dei PBF e del file
  della traccia. Fa eccezione una foto aggiunta dal pannello «Gallery»: non salva la traccia, quindi
  serve «Enrich Ec Track».

Cosa fa sbagliare chi non lo conosce:

- **L'import può cancellare i dati conservati.** `OutSourceImporterUpdatedAtCommand` ›
  `importerSentieriSardegna()` cancella i POI e le tracce importati che non trova nella risposta della
  fonte. Se gli indirizzi scritti nello script tornassero a rispondere con un JSON senza gli ID
  attuali, anche una lista vuota, si perderebbero tutti. Il blocco ferma lo script, non il comando
  `geohub:out_source_importer_updated_at` lanciato a mano con il provider `sentierisardegna`.
- **Togliere il blocco non basta a riattivare l'import.** Va rimessa anche la voce nello scheduler, e
  prima vanno rivisti gli indirizzi nello script: al 17/12/2026 rispondevano 404.
- **Annullare il commit di oc:9177 riaccende tutto insieme:** rimette la voce oraria e toglie il
  blocco.

## Perché così

- **Spegnere l'import senza cancellare l'app** (oc:9177): gli indirizzi da cui leggeva non esistono
  più e lo script rigenerava ogni ora i file della 32 anche quando non cambiava niente, ma i dati
  potrebbero ancora servire.
- **Script bloccato invece che eliminato** (oc:9177): la copia resta dove la si cerca, e non può
  partire per sbaglio.
- **File rigenerati a mano** (oc:9177): sulla 32 non deve girare più niente in automatico, e le
  modifiche sono poche.

## Come ci siamo arrivati

- **Import orario dallo scheduler** (oc:9177, superato): aveva senso finché la fonte era aggiornata.
  Rigenerava anche i file dei POI, il config e i PBF, quindi quelle modifiche fatte da Nova andavano
  online da sole entro un'ora: è la cosa che cambia per chi usava la 32. I POI dentro i file delle
  tracce e l'indice di Elastic non li aggiornava nemmeno prima.
- **Bloccare anche i singoli comandi artisan per la 32** (oc:9177, scartato): avrebbe toccato dieci
  comandi, alcuni usati anche da CAI Parma ed EUMA, per impedire un lancio a mano che nessuno fa.
- **Rigenerare i file una volta al giorno** con `geohub:index-tracks 32 --no-elastic`, come per Parco
  Maremma e FIE (oc:9177, scartato): terrebbe un processo automatico sulla 32. È la strada da
  riprendere se le modifiche da Nova tornassero frequenti.
