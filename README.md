# Progetto PW - Sistema di Gestione Email e Campagne

PW è una piattaforma web basata su PHP progettata per la gestione di campagne email, database di contatti (rubrica) e monitoraggio delle performance (click e aperture).

## Caratteristiche Principali

- **Gestione Rubrica**: Aggiungi, modifica ed elimina contatti. Gestione automatica delle disiscrizioni con token univoci.
- **Invio Email**: Invia email HTML personalizzate a gruppi di contatti utilizzando PHPMailer e server SMTP.
- **Template Footer**: Crea e gestisci template per il footer delle email con supporto per tag personalizzati (es. link di disiscrizione).
- **Monitoraggio (Tracking)**:
  - **Aperture**: Traccia quando un'email viene aperta tramite un'immagine invisibile.
  - **Click**: Traccia i click sui link contenuti nelle email.
- **Statistiche**: Visualizza le statistiche di invio, aperture e click.
- **Sicurezza**: Protezione CSRF integrata per tutte le operazioni POST.

## Struttura del Progetto

- `pw.php`: Interfaccia principale e logica di gestione.
- `track-open.php`: Gestisce il tracciamento delle aperture delle email.
- `track-click.php`: Gestisce il tracciamento dei click sui link.
- `unsubscribe.php`: Pagina per la gestione della disiscrizione degli utenti.
- `view-email.php`: Consente di visualizzare la versione web delle email inviate.
- `view_statistics.php`: Dashboard per la visualizzazione delle statistiche della campagna.
- `*.sql`: Script per l'inizializzazione del database MySQL.

## Requisiti

- PHP 7.4 o superiore.
- MySQL/MariaDB.
- PHPMailer (incluso nel progetto).
- Connessione a un server SMTP per l'invio delle email.

## Installazione

1. Clona il repository.
2. Importa i file `.sql` nel tuo database MySQL.
3. Configura le credenziali del database e del server SMTP nel file `pw.php` (variabili `$mysqli`, `$smtp_host`, ecc.).
4. Assicurati che le directory abbiano i permessi di scrittura necessari per i log (`debug.log`, `error.log`).

## Note sulla Sicurezza

Assicurati di configurare correttamente le variabili di ambiente e di non esporre file di configurazione sensibili pubblicamente.
