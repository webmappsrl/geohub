# geohub

Backend Laravel 8 (PHP 7.4, Nova 3) di Geohub. Il repo è **pubblico**: nessun IP, hostname
interno, credenziale o dettaglio di configurazione dei server nei file e nei commit — i dettagli
operativi vivono nei ticket Orchestrator e sulle macchine.

## Conoscenza

| Argomento | Cosa copre | Pagina |
|---|---|---|
| Sicurezza PHP del server (post PHP2Shell) | Da dove arrivano i fix PHP di prod, perché non si fa l'upgrade major, riesame agosto 2027 | [docs/knowledge/php2shell-sicurezza-server-geohub.md](docs/knowledge/php2shell-sicurezza-server-geohub.md) |
| Ricerca delle tracce con Elastic | Chi scrive e chi legge gli indici, perché il nodo è privato, come si ripristina il servizio | [docs/knowledge/elastic-geohub.md](docs/knowledge/elastic-geohub.md) |
| Import dei POI da OSM | Da quali servizi esterni dipende (Overpass, API OSM, Wikimedia), le loro regole su User-Agent e retry, come si reimporta un POI | [docs/knowledge/import-poi-osm-servizi-esterni.md](docs/knowledge/import-poi-osm-servizi-esterni.md) |
| Foto dei POI da Wikimedia | Chi crea i media delle foto (sync e `update_pois_from_osm`), perché nascono i doppioni in galleria, come si riallinea con `--align-gallery` | [docs/knowledge/foto-poi-wikimedia.md](docs/knowledge/foto-poi-wikimedia.md) |
| Sardegna Sentieri (app 32) | Perché l'import è spento, come si pubblicano le modifiche fatte da Nova, cosa rischia chi lo riattiva | [docs/knowledge/sardegna-sentieri-app-32.md](docs/knowledge/sardegna-sentieri-app-32.md) |
