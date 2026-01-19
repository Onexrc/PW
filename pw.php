<?php
// Abilita la visualizzazione degli errori
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Avvia la sessione
session_start();

// Includi i file di PHPMailer
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

// Funzione di logging personalizzata
function debug_log($message) {
    error_log(date("Y-m-d H:i:s") . " - Debug: $message\n", 3, __DIR__ . "/debug.log");
}

// Aggiungi questa funzione per rimuovere il footer esistente
function removeExistingFooter($html, $footer) {
    $footer = trim($footer);
    $escapedFooter = preg_quote($footer, '/');
    $pattern = '/\s*' . $escapedFooter . '\s*$/s';
    $cleanHtml = preg_replace($pattern, '', $html);
    if ($cleanHtml === $html) {
        $footerStart = strpos($footer, '<');
        $footerEnd = strrpos($footer, '>');
        if ($footerStart !== false && $footerEnd !== false) {
            $footerTags = substr($footer, $footerStart, $footerEnd - $footerStart + 1);
            $pattern = '/' . preg_quote($footerTags, '/') . '.*?' . preg_quote($footerTags, '/') . '/s';
            $cleanHtml = preg_replace($pattern, '', $html);
        }
    }
    return $cleanHtml;
}

// Gestore errori personalizzato
function custom_error_handler($errno, $errstr, $errfile, $errline) {
    $message = date("Y-m-d H:i:s") . " - Error: [$errno] $errstr - $errfile:$errline\n";
    error_log($message, 3, __DIR__ . "/error.log");
}
set_error_handler("custom_error_handler");

debug_log("Script avviato");

// Funzione per gestire gli errori MySQL
function handleMySQLError($mysqli) {
    if ($mysqli->errno == 1062) { // Codice errore per chiave duplicata
        return "L'indirizzo email è già presente nella rubrica.";
    } else {
        return "Si è verificato un errore durante l'operazione: " . $mysqli->error;
    }
}
// Impostazioni SMTP
$smtp_host = "HOST";
$smtp_port = 465;
$smtp_username = "EMAIL";
$smtp_password = "PASS";
$smtp_security = "ssl";

// Connessione al database
function connectDB() {
    $mysqli = new mysqli("localhost", "DB", "PASS", "USER");
    if ($mysqli->connect_errno) {
        throw new Exception("Connessione al MySQL fallita: " . $mysqli->connect_error);
    }
     $mysqli->set_charset("utf8mb4");
     $mysqli->query("SET collation_connection = utf8mb4_general_ci");
    return $mysqli;
}

// Funzione per generare un token di cancellazione univoco
function generateUnsubscribeToken($email) {
    return hash('sha256', $email . time() . random_bytes(16));
}

// Funzioni per la gestione della rubrica
function aggiungiContatto($nome, $email) {
    $mysqli = connectDB();

    // Controlla se il contatto esiste già
    $stmt_check = $mysqli->prepare("SELECT id, is_subscribed FROM rubrica WHERE email = ?");
    $stmt_check->bind_param("s", $email);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $existing_contact = $result_check->fetch_assoc();
    $stmt_check->close();

    if ($existing_contact) {
        if ($existing_contact['is_subscribed'] == 0) {
            // Esiste ma è disiscritto, quindi lo riattiviamo e aggiorniamo il nome
            $stmt_update = $mysqli->prepare("UPDATE rubrica SET nome = ?, is_subscribed = 1 WHERE id = ?");
            $stmt_update->bind_param("si", $nome, $existing_contact['id']);
            $stmt_update->execute();
            $mysqli->close();
            return ['success' => true, 'message' => 'Contatto esistente riattivato con successo.'];
        } else {
            // Esiste ed è già iscritto, quindi è un duplicato
            $mysqli->close();
            return ['success' => false, 'message' => "L'indirizzo email è già presente nella rubrica."];
        }
    } else {
        // Non esiste, quindi lo inseriamo come nuovo contatto
        $token = generateUnsubscribeToken($email);
        $stmt_insert = $mysqli->prepare("INSERT INTO rubrica (nome, email, unsubscribe_token, is_subscribed) VALUES (?, ?, ?, 1)");
        $stmt_insert->bind_param("sss", $nome, $email, $token);
        $stmt_insert->execute();
        $mysqli->close();
        return ['success' => true, 'message' => 'Contatto aggiunto con successo.'];
    }
}

function getContatti() {
    $mysqli = connectDB();
    $sql = "SELECT id, nome, email, unsubscribe_token FROM rubrica WHERE is_subscribed = 1 ORDER BY nome";
    $result = $mysqli->query($sql);
    $contatti = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $contatti[] = $row;
        }
    }
    $mysqli->close();
    return $contatti;
}

function getUnsubscribedContatti() {
    $mysqli = connectDB();
    $sql = "SELECT id, nome, email FROM rubrica WHERE is_subscribed = 0 ORDER BY nome";
    $result = $mysqli->query($sql);
    $contatti = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $contatti[] = $row;
        }
    }
    $mysqli->close();
    return $contatti;
}


function getContattoById($id) {
    $mysqli = connectDB();
    $sql = "SELECT id, nome, email FROM rubrica WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $contatto = $result->fetch_assoc();
    $mysqli->close();
    return $contatto;
}

function updateContatto($id, $nome, $email) {
    $mysqli = connectDB();
    $sql = "UPDATE rubrica SET nome = ?, email = ? WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("ssi", $nome, $email, $id);
    $result = $stmt->execute();
    $mysqli->close();
    return $result;
}

function resubscribeContatto($id) {
    $mysqli = connectDB();
    $sql = "UPDATE rubrica SET is_subscribed = 1 WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $id);
    $result = $stmt->execute();
    $mysqli->close();
    return $result;
}

function eliminaContatto($id) {
    $mysqli = connectDB();
    $sql = "DELETE FROM rubrica WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $id);
    $result = $stmt->execute();
    $mysqli->close();
    return $result;
}

// Funzione per salvare il footer nel database
function salvaFooter($name, $footerHtml) {
    $mysqli = connectDB();
    $sql = "INSERT INTO footer_templates (name, html_content) VALUES (?, ?)";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("ss", $name, $footerHtml);
    $result = $stmt->execute();
    $newFooterId = $result ? $mysqli->insert_id : false;
    $mysqli->close();
    return $newFooterId;
}

function updateFooter($id, $name, $footerHtml) {
    $mysqli = connectDB();
    $sql = "UPDATE footer_templates SET name = ?, html_content = ? WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("ssi", $name, $footerHtml, $id);
    $result = $stmt->execute();
    $mysqli->close();
    return $result;
}

function deleteFooter($id) {
    $mysqli = connectDB();
    $sql = "DELETE FROM footer_templates WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $id);
    $result = $stmt->execute();
    $mysqli->close();
    return $result;
}

function getFooters() {
    $mysqli = connectDB();
    $sql = "SELECT id, name, html_content FROM footer_templates ORDER BY name";
    $result = $mysqli->query($sql);
    $footers = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $footers[] = $row;
        }
    }
    $mysqli->close();
    return $footers;
}

function getFooterById($id) {
    $mysqli = connectDB();
    $sql = "SELECT id, name, html_content FROM footer_templates WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $footer = $result->fetch_assoc();
    $mysqli->close();
    return $footer;
}

//  funzione per recuperare le email inviate dal database
function getSentEmails($limit = 10, $offset = 0) {
    $mysqli = connectDB();
    $sql = "SELECT id, recipient, subject FROM emails ORDER BY id DESC LIMIT ? OFFSET ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("ii", $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    $emails = [];
    while ($row = $result->fetch_assoc()) {
        $emails[] = $row;
    }
    $mysqli->close();
    return $emails;
}

function getEmailCount() {
    $mysqli = connectDB();
    $result = $mysqli->query("SELECT COUNT(*) as count FROM emails");
    $row = $result->fetch_assoc();
    $mysqli->close();
    return $row['count'];
}

// Aggiungi questa nuova funzione per eliminare un'email
function deleteEmail($id) {
    $mysqli = connectDB();
    $sql = "DELETE FROM emails WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("s", $id);
    $result = $stmt->execute();
    $mysqli->close();
    return $result;
}

// Funzione per svuotare la tabella delle email inviate
function svuotaEmailInviate() {
    $mysqli = connectDB();
    // TRUNCATE è più efficiente di DELETE per svuotare una tabella
    $sql = "TRUNCATE TABLE emails";
    $result = $mysqli->query($sql);
    $mysqli->close();
    return $result;
}

// Funzione per eliminare le email più vecchie di un certo numero di giorni
function eliminaEmailVecchie($giorni) {
    $mysqli = connectDB();
    $sql = "DELETE FROM emails WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $giorni);
    $result = $stmt->execute();
    $mysqli->close();
    return $result;
}

// Funzione per inviare email
function inviaEmail($mittente, $nomeVisualizzato, $destinatari, $oggetto, $html, $footerId) {
    global $smtp_host, $smtp_port, $smtp_username, $smtp_password, $smtp_security;

    $mail = new PHPMailer(true);
 
    try {
        // Impostazioni del server
        $mail->SMTPDebug = 0; // Disable SMTP debugging
        $mail->isSMTP();
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_username;
        $mail->Password   = $smtp_password;
        $mail->SMTPSecure = 'ssl';
        $mail->Port       = $smtp_port;
        $mail->CharSet    = 'UTF-8';
        
        // Mittente
        $mail->setFrom($mittente, $nomeVisualizzato);
        
        // Destinatari
        foreach ($destinatari as $destinatario) {
            $mail->addAddress($destinatario);
        }

        // Contenuto
        $mail->isHTML(true);
        $mail->Subject = html_entity_decode($oggetto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        // Recupera il token di cancellazione per questo destinatario
        $mysqli = connectDB();
        $sql = "SELECT unsubscribe_token FROM rubrica WHERE email = ?";
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param("s", $destinatario);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $unsubscribe_token = $row['unsubscribe_token'];
        $mysqli->close();

        // Genera l'URL di cancellazione
        $unsubscribe_url = "https://adinnovate.net/unsubscribe.php?token=" . $unsubscribe_token;
        
        // Genera un ID univoco per l'email
        $id = uniqid();
        
        // Includi un URL univoco nell'email
        $url = "https://adinnovate.net/view-email.php?id=" . $id;
        
        // Recupera il footer selezionato
        $footer = $footerId ? getFooterById($footerId) : null;
        $footerHtml = $footer ? $footer['html_content'] : '';

        // Sostituisci il placeholder {{unsubscribe_url}} nel footer
        $footerHtml = str_replace('{{unsubscribe_url}}', $unsubscribe_url, $footerHtml);

        $fullHtmlContent = "
        <!DOCTYPE html>
        <html lang='it'>
        <head>
            <meta charset='UTF-8'>
            <title>{$oggetto}</title>
        </head>
        <body>
            <center><p>Clicca <a href='{$url}'>qui</a> per visualizzare l'email.</p></center>
            {$html}
            {$footerHtml}
        </body>
        </html>
        ";

        $mail->Body = $fullHtmlContent;
        $mail->AltBody = strip_tags($html . $footerHtml) . "\n\nVisualizza l'email: {$url}";

        $mail->send();
        debug_log("Email inviata con successo");

        // Salva i dettagli dell'email nel database
        $mysqli = connectDB();
        $sql = "INSERT INTO emails (id, recipient, subject, body, footer) VALUES (?, ?, ?, ?, ?)";
        $stmt = $mysqli->prepare($sql);
        $decodedOggetto = html_entity_decode($oggetto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        foreach ($destinatari as $destinatario) {
            $stmt->bind_param("sssss", $id, $destinatario, $decodedOggetto, $html, $footerHtml);
            $stmt->execute();
        }
        $mysqli->close();

        debug_log("Email inviata a " . count($destinatari) . " destinatari e dettagli salvati nel database");

        return true;
    } catch (Exception $e) {
        debug_log("Errore nell'invio dell'email: " . $mail->ErrorInfo);
        throw new Exception("Impossibile inviare il messaggio. Errore del mailer: {$mail->ErrorInfo}");
    }
}


// Funzione per generare un token CSRF
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Funzione per verificare il token CSRF
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

$message = '';
$messageType = '';
$emailToReuse = null;
$contactToEdit = null;
$footerToEdit = null;

// Gestione per la modifica di un contatto (GET)
if (isset($_GET['action']) && $_GET['action'] === 'edit_contact' && isset($_GET['id'])) {
    $contactId = filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
    $contactToEdit = getContattoById($contactId);
}

// Gestione per la modifica di un footer (GET)
if (isset($_GET['action']) && $_GET['action'] === 'edit_footer' && isset($_GET['id'])) {
    $footerId = filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
    $footerToEdit = getFooterById($footerId);
}

// Gestione del form per l'aggiunta di un contatto
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["submit_contatto"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        $nome = htmlspecialchars(strip_tags($_POST["nome"] ?? ''), ENT_QUOTES, 'UTF-8');
        $email = filter_input(INPUT_POST, "email", FILTER_SANITIZE_EMAIL);
        $contactId = filter_input(INPUT_POST, 'contact_id', FILTER_SANITIZE_NUMBER_INT);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if ($contactId) { // Update
                $result = updateContatto($contactId, $nome, $email);
                $_SESSION['message'] = $result ? 'Contatto aggiornato con successo!' : 'Errore durante l\'aggiornamento del contatto.';
                $_SESSION['messageType'] = 'success';
            } else { // Insert
                $result = aggiungiContatto($nome, $email);$_SESSION['message'] = $result['message'];$_SESSION['messageType'] = $result['success'] ? 'success' : 'error';
            }
        } else {
            $_SESSION['message'] = "Indirizzo email non valido.";
            $_SESSION['messageType'] = 'error';
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Gestione per ri-sottoscrivere un contatto
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["resubscribe_contact"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        $contactId = filter_input(INPUT_POST, 'contact_id', FILTER_SANITIZE_NUMBER_INT);
        if (resubscribeContatto($contactId)) {
            $_SESSION['message'] = 'Contatto riattivato con successo!';
            $_SESSION['messageType'] = 'success';
        } else {
            $_SESSION['message'] = 'Errore durante la riattivazione del contatto.';
            $_SESSION['messageType'] = 'error';
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Gestione recupero footer web version
function getEmailById($id) {
    $mysqli = connectDB();
    $sql = "SELECT id, recipient, subject, body, footer FROM emails WHERE id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $email = $result->fetch_assoc();
    $stmt->close();
    $mysqli->close();
    return $email;
}

// Gestione del form per il footer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["submit_footer"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        $footerName = htmlspecialchars(strip_tags($_POST["footer_name"] ?? ''), ENT_QUOTES, 'UTF-8');
        $footerHtml = $_POST["footer_html"];
        $footerId = filter_input(INPUT_POST, 'footer_id', FILTER_SANITIZE_NUMBER_INT);

        if ($footerId) { // Update
            $result = updateFooter($footerId, $footerName, $footerHtml);
            $_SESSION['message'] = $result ? "Footer aggiornato con successo!" : "Errore nell'aggiornamento del footer.";
            $_SESSION['messageType'] = $result ? 'success' : 'error';
        } else {
            $newFooterId = salvaFooter($footerName, $footerHtml);
            if ($newFooterId) {
                $_SESSION['message'] = "Footer salvato con successo!";
                $_SESSION['messageType'] = 'success';
            } else {
                $_SESSION['message'] = "Errore nel salvataggio del footer.";
                $_SESSION['messageType'] = 'error';
            }
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Gestione dell'eliminazione di un footer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["delete_footer"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        $footerId = filter_input(INPUT_POST, "footer_id", FILTER_SANITIZE_NUMBER_INT);
        if (deleteFooter($footerId)) {
            $_SESSION['message'] = "Footer eliminato con successo!";
            $_SESSION['messageType'] = 'success';
        } else {
            $_SESSION['message'] = "Errore nell'eliminazione del footer.";
            $_SESSION['messageType'] = 'error';
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Gestione dell'eliminazione di un contatto
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["elimina_contatto"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        $id = filter_input(INPUT_POST, "contatto_selezionato", FILTER_SANITIZE_NUMBER_INT);
        if (eliminaContatto($id)) {
            $_SESSION['message'] = "Contatto eliminato con successo!";
            $_SESSION['messageType'] = 'success';
        } else {
            $_SESSION['message'] = "Errore nell'eliminazione del contatto.";
            $_SESSION['messageType'] = 'error';
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Aggiungi questo nuovo handler per l'eliminazione dell'email
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["delete_email"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        $emailId = htmlspecialchars(strip_tags($_POST["email_id"] ?? ''), ENT_QUOTES, 'UTF-8');
        if (deleteEmail($emailId)) {
            $_SESSION['message'] = "Email eliminata con successo!";
            $_SESSION['messageType'] = 'success';
        } else {
            $_SESSION['message'] = "Errore nell'eliminazione dell'email.";
            $_SESSION['messageType'] = 'error';
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Gestione per svuotare la lista delle email inviate
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["svuota_email"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        if (svuotaEmailInviate()) {
            $_SESSION['message'] = "La lista delle email inviate è stata svuotata con successo!";
            $_SESSION['messageType'] = 'success';
        } else {
            $_SESSION['message'] = "Errore durante lo svuotamento della lista delle email.";
            $_SESSION['messageType'] = 'error';
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Gestione per eliminare le email più vecchie di 60 giorni
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["elimina_email_vecchie"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        if (eliminaEmailVecchie(60)) {
            $_SESSION['message'] = "Le email più vecchie di 60 giorni sono state eliminate con successo!";
            $_SESSION['messageType'] = 'success';
        } else {
            $_SESSION['message'] = "Errore durante l'eliminazione delle email vecchie.";
            $_SESSION['messageType'] = 'error';
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

$footers = getFooters();
// Gestione del form per l'invio email
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST["submit_email"])) {
    if (verifyCSRFToken($_POST['csrf_token'])) {
        $mittente = "dem@adinnovate.net"; // Indirizzo email predefinito
        $nomeVisualizzato = htmlspecialchars(strip_tags($_POST["nome_visualizzato"] ?? ''), ENT_QUOTES, 'UTF-8');
        $destinatari = isset($_POST["destinatari"]) ? $_POST["destinatari"] : [];
        $oggetto = $_POST["oggetto"];
        $html = $_POST["html"];

        $destinatari_validi = array_filter($destinatari, function($email) {
            return filter_var($email, FILTER_VALIDATE_EMAIL);
        });

        if (empty($destinatari_validi)) {
            $_SESSION['message'] = "Nessun indirizzo email valido selezionato";
            $_SESSION['messageType'] = 'error';
        } else {
            $selectedFooter = isset($_POST["footer_selection"]) ? $_POST["footer_selection"] : null;

try {
    if (inviaEmail($mittente, $nomeVisualizzato, $destinatari_validi, $oggetto, $html, $selectedFooter)) {
        $_SESSION['message'] = "Email inviata correttamente a " . count($destinatari_validi) . " destinatari!";
        $_SESSION['messageType'] = 'success';
    }
} catch (Exception $e) {
    $_SESSION['message'] = "Errore nell'invio dell'email: " . $e->getMessage();
    $_SESSION['messageType'] = 'error';
}
        }
    } else {
        $_SESSION['message'] = "Token CSRF non valido";
        $_SESSION['messageType'] = 'error';
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Aggiungi questa nuova sezione per gestire la richiesta di riutilizzo dell'email
if (isset($_GET['action']) && $_GET['action'] === 'reuse' && isset($_GET['id'])) {
    $emailId = htmlspecialchars(strip_tags($_GET['id']));
    $mysqli = connectDB();
    $stmt = $mysqli->prepare("SELECT recipient, subject, body FROM emails WHERE id = ?");
    $stmt->bind_param("s", $emailId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $body = $row['body'];
        
        // Rimuovi il link "Clicca qui per visualizzare l'email" se presente
        $body = preg_replace('/<center><p>Clicca <a href=\'.*?\'>qui<\/a> per visualizzare l\'email\.<\/p><\/center>/', '', $body);
        
        $emailToReuse = [
            'recipient' => $row['recipient'],
            'subject' => $row['subject'],
            'body' => $body
        ];
    }
    $mysqli->close();
}

// Recupera il messaggio dalla sessione, se presente
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $messageType = $_SESSION['messageType'];
    // Rimuovi il messaggio dalla sessione dopo averlo recuperato
    unset($_SESSION['message']);
    unset($_SESSION['messageType']);
}

$unsubscribedContatti = getUnsubscribedContatti();
$contatti = getContatti();
$emailsPerPage = 10;
$currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($currentPage - 1) * $emailsPerPage;

$totalEmails = getEmailCount();
$totalPages = ceil($totalEmails / $emailsPerPage);

$emails = getSentEmails($emailsPerPage, $offset);

// Funzione per contare le email più vecchie di X giorni
function getOldEmailsCount($giorni) {
    $mysqli = connectDB();
    $sql = "SELECT COUNT(*) as count FROM emails WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("i", $giorni);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $mysqli->close();
    return $row['count'] ?? 0;
}
$oldEmailsCount = getOldEmailsCount(60);

debug_log("Script completato");
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestione Email, Rubrica e Footer</title>
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <script>
        function updatePreview(inputId, previewId) {
            var htmlContent = document.getElementById(inputId).value;
            var previewFrame = document.getElementById(previewId);
            // Per evitare problemi di sicurezza e rendering, è meglio usare un blob URL
            var blob = new Blob([htmlContent], {type: 'text/html'});
            previewFrame.src = URL.createObjectURL(blob);
        }
    </script>
</head>
<body class="bg-gray-100 min-h-screen py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-7xl mx-auto space-y-8">
        <?php if ($message): ?>
            <div class="p-4 rounded <?php echo $messageType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
		<!-- Form per l'Invio Email -->
        <div class="bg-white p-8 rounded-lg shadow-md">
            <h2 class="text-2xl font-bold mb-6 text-center text-gray-800">Invio Email</h2>
            <form method="post" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="mittente" value="dem@adinnovate.net">
                <div>
                    <label for="mittente" class="block text-sm font-medium text-gray-700">Mittente:</label>
                    <p class="mt-1 block w-full rounded-md border-gray-300 bg-gray-100 py-2 px-3">dem@adinnovate.net</p>
                </div>
                <div>
                    <label for="nome_visualizzato" class="block text-sm font-medium text-gray-700">Nome visualizzato:</label>
                    <input type="text" name="nome_visualizzato" id="nome_visualizzato" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                </div>
                <div>
                    <label for="destinatari" class="block text-sm font-medium text-gray-700">Destinatari:</label>
                    <select name="destinatari[]" id="destinatari" multiple required class="mt-1 block w-full">
                        <?php foreach ($contatti as $contatto): ?>
                            <option value="<?php echo htmlspecialchars($contatto['email']); ?>">
                                <?php echo htmlspecialchars($contatto['nome'] . ' (' . $contatto['email'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                     <label for="oggetto" class="block text-sm font-medium text-gray-700">Oggetto:</label>
            <input type="text" name="oggetto" id="oggetto" value="<?php echo $emailToReuse ? htmlspecialchars($emailToReuse['subject']) : ''; ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="html" class="block text-sm font-medium text-gray-700">Codice HTML del corpo:</label>
                        <textarea name="html" id="html" rows="25" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" oninput="updatePreview('html', 'preview-frame-body')"><?php echo $emailToReuse ? htmlspecialchars($emailToReuse['body']) : ''; ?></textarea>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Anteprima HTML del corpo:</label>
                        <iframe id="preview-frame-body" class="w-full h-full mt-1 border rounded-md" style="min-height: 540px;"></iframe>
                    </div>
                </div>
                <div>
    <label for="footer_selection" class="block text-sm font-medium text-gray-700">Seleziona Footer:</label>
    <select name="footer_selection" id="footer_selection" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
        <option value="">Nessun footer</option>
        <?php foreach ($footers as $footer): ?>
            <option value="<?php echo $footer['id']; ?>"><?php echo htmlspecialchars($footer['name']); ?></option>
        <?php endforeach; ?>
    </select>
</div>
                <div>
                    <button type="submit" name="submit_email" class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                        Invia Email
                    </button>
                </div>
            </form>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- Colonna Sinistra: Rubrica e Email Inviate -->
            <div class="space-y-8">
                <!-- Gestione Rubrica -->
                <div class="bg-white p-8 rounded-lg shadow-md">
                    <h2 class="text-2xl font-bold mb-6 text-center text-gray-800"><?php echo $contactToEdit ? 'Modifica Contatto' : 'Gestione Rubrica'; ?></h2>
                    <!-- Form per l'aggiunta/modifica di un contatto -->
                    <div>
                        <h3 class="text-lg font-semibold mb-2"><?php echo $contactToEdit ? 'Modifica i dati del contatto:' : 'Aggiungi nuovo contatto:'; ?></h3>
                        <form method="post" class="space-y-4">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            <?php if ($contactToEdit): ?>
                                <input type="hidden" name="contact_id" value="<?php echo $contactToEdit['id']; ?>">
                            <?php endif; ?>
                            <div>
                                <label for="nome" class="block text-sm font-medium text-gray-700">Nome:</label>
                                <input type="text" name="nome" id="nome" value="<?php echo $contactToEdit ? htmlspecialchars($contactToEdit['nome']) : ''; ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            </div>
                            <div>
                                <label for="email" class="block text-sm font-medium text-gray-700">Email:</label>
                                <input type="email" name="email" id="email" value="<?php echo $contactToEdit ? htmlspecialchars($contactToEdit['email']) : ''; ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            </div>
                            <button type="submit" name="submit_contatto" class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white <?php echo $contactToEdit ? 'bg-blue-600 hover:bg-blue-700' : 'bg-green-600 hover:bg-green-700'; ?> focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                <?php echo $contactToEdit ? 'Aggiorna Contatto' : 'Aggiungi Contatto'; ?>
                            </button>
                        </form>
                    </div>
                    <!-- Lista contatti -->
                    <div class="mt-8">
                        <h3 class="text-lg font-semibold mb-2">Contatti salvati:</h3>
                        <div class="relative border rounded-md" style="max-height: 300px; overflow-y: auto;">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-100 sticky top-0">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nome</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Email</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Azioni</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($contatti as $contatto): ?>
                                        <tr>
                                            <td class="px-4 py-2 whitespace-nowrap"><?php echo htmlspecialchars($contatto['nome']); ?></td>
                                            <td class="px-4 py-2 whitespace-nowrap"><?php echo htmlspecialchars($contatto['email']); ?></td>
                                            <td class="px-4 py-2 whitespace-nowrap text-sm font-medium">
                                                <a href="?action=edit_contact&id=<?php echo $contatto['id']; ?>" class="text-indigo-600 hover:text-indigo-900">Modifica</a>
                                                <form method="post" class="inline ml-4">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="contatto_selezionato" value="<?php echo $contatto['id']; ?>">
                                                    <button type="submit" name="elimina_contatto" class="text-red-600 hover:text-red-900" onclick="return confirm('Sei sicuro di voler eliminare questo contatto?');">Elimina</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Lista contatti disiscritti -->
                    <div class="mt-8">
                        <h3 class="text-lg font-semibold mb-2">Contatti Disiscritti:</h3>
                        <div class="relative border rounded-md" style="max-height: 200px; overflow-y: auto;">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-100 sticky top-0">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nome</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Email</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Azione</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($unsubscribedContatti as $contatto): ?>
                                        <tr>
                                            <td class="px-4 py-2 whitespace-nowrap"><?php echo htmlspecialchars($contatto['nome']); ?></td>
                                            <td class="px-4 py-2 whitespace-nowrap"><?php echo htmlspecialchars($contatto['email']); ?></td>
                                            <td class="px-4 py-2 whitespace-nowrap text-sm font-medium">
                                                <form method="post" class="inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                    <input type="hidden" name="contact_id" value="<?php echo $contatto['id']; ?>">
                                                    <button type="submit" name="resubscribe_contact" class="text-green-600 hover:text-green-900">Riattiva</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Email Inviate -->
                <div class="bg-white p-8 rounded-lg shadow-md">
                    <h2 class="text-2xl font-bold mb-6 text-center text-gray-800">Email Inviate</h2>
                    <?php if (!empty($emails)): ?>
                        <table class="min-w-full divide-y divide-gray-200 mb-4">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Destinatario</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Oggetto</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Azioni</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($emails as $email): ?>
                                <tr>
                                    <td class="px-6 py-4 break-words" title="<?php echo htmlspecialchars($email['recipient']); ?>"><?php echo htmlspecialchars($email['recipient']); ?></td>
                                    <td class="px-6 py-4 break-words" title="<?php echo htmlspecialchars($email['subject']); ?>"><?php echo htmlspecialchars($email['subject']); ?></td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <a href="?action=reuse&id=<?php echo $email['id']; ?>" class="text-indigo-600 hover:text-indigo-900 mr-2">Riutilizza</a>
                                        <form method="post" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                            <input type="hidden" name="email_id" value="<?php echo $email['id']; ?>">
                                            <button type="submit" name="delete_email" class="text-red-600 hover:text-red-900" onclick="return confirm('Sei sicuro di voler eliminare questa email?');">
                                                Elimina
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <div class="flex justify-between items-center mt-4">
                            <div>
                                Pagina <?php echo $currentPage; ?> di <?php echo $totalPages; ?>
                            </div>
                            <div>
                                <?php if ($currentPage > 1): ?>
                                    <a href="?page=<?php echo $currentPage - 1; ?>" class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                        Precedente
                                    </a>
                                <?php endif; ?>
                                
                                <?php if ($currentPage < $totalPages): ?>
                                    <a href="?page=<?php echo $currentPage + 1; ?>" class="ml-3 inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                        Successiva
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mt-6 border-t pt-4 text-right">
                            <form method="post" class="inline-flex items-center space-x-2">
                                <span class="text-sm text-gray-500 mr-2">Email più vecchie di 60gg: <strong><?php echo $oldEmailsCount; ?></strong></span>
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                
                                <button type="submit" name="svuota_email" class="px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500" onclick="return confirm('Sei sicuro di voler eliminare TUTTE le email inviate? Questa azione è irreversibile.');">
                                    Svuota Intera Lista
                                </button>

                                <button type="submit" name="elimina_email_vecchie" class="px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" onclick="return confirm('Sei sicuro di voler eliminare le email più vecchie di 60 giorni? Questa azione è irreversibile.');">
                                    Elimina Vecchie (>60gg)
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <p class="text-center text-gray-500">Nessuna email inviata.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Colonna Destra: Gestione Footer -->
            <div class="space-y-8">
                <!-- Form per il Footer -->
                <div class="bg-white p-8 rounded-lg shadow-md">
                    <h2 class="text-2xl font-bold mb-6 text-center text-gray-800"><?php echo $footerToEdit ? 'Modifica Footer' : 'Crea Nuovo Footer'; ?></h2>
                    <form method="post" class="space-y-4">
                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                        <?php if ($footerToEdit): ?>
                            <input type="hidden" name="footer_id" value="<?php echo $footerToEdit['id']; ?>">
                        <?php endif; ?>
                        <div>
                            <label for="footer_name" class="block text-sm font-medium text-gray-700">Nome del Footer:</label>
                            <input type="text" name="footer_name" id="footer_name" value="<?php echo $footerToEdit ? htmlspecialchars($footerToEdit['name']) : ''; ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                        </div>
                        <div>
                            <label for="footer_html" class="block text-sm font-medium text-gray-700">Codice HTML del Footer:</label>
                            <textarea name="footer_html" id="footer_html" rows="5" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" oninput="updatePreview('footer_html', 'preview-frame-footer')"><?php echo $footerToEdit ? htmlspecialchars($footerToEdit['html_content']) : ''; ?></textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Anteprima HTML del Footer:</label>
                            <iframe id="preview-frame-footer" class="mt-1 w-full h-32 border rounded-md"></iframe>
                        </div>
                        <div>
                            <button type="submit" name="submit_footer" class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white <?php echo $footerToEdit ? 'bg-blue-600 hover:bg-blue-700' : 'bg-green-600 hover:bg-green-700'; ?> focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                <?php echo $footerToEdit ? 'Aggiorna Footer' : 'Salva Footer'; ?>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Footer Disponibili -->
                <div class="bg-white p-8 rounded-lg shadow-md">
                    <h2 class="text-2xl font-bold mb-6 text-center text-gray-800">Footer Disponibili</h2>
                    <?php
                    $footers = getFooters();
                    if (!empty($footers)):
                    ?>
                    <ul class="divide-y divide-gray-200">
                        <?php foreach ($footers as $footer): ?>
                        <li class="py-4 flex flex-col">
                            <div class="flex justify-between items-center mb-2">
                                <h3 class="text-lg font-semibold"><?php echo htmlspecialchars($footer['name']); ?></h3>
                                <div class="flex-shrink-0 ml-4">
                                    <button type="button" onclick="toggleFooterCode('footer-code-<?php echo $footer['id']; ?>')" class="text-gray-600 hover:text-gray-900 mr-4 text-sm">Mostra/Nascondi Codice</button>
                                    <a href="?action=edit_footer&id=<?php echo $footer['id']; ?>" class="text-indigo-600 hover:text-indigo-900">Modifica</a>
                                    <form method="post" class="inline ml-4">
                                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                        <input type="hidden" name="footer_id" value="<?php echo $footer['id']; ?>">
                                        <button type="submit" name="delete_footer" class="text-red-600 hover:text-red-900" onclick="return confirm('Sei sicuro di voler eliminare questo footer?');">Elimina</button>
                                    </form>
                                </div>
                            </div>
                            <pre id="footer-code-<?php echo $footer['id']; ?>" class="hidden mt-2 text-xs text-gray-700 bg-gray-50 p-3 rounded overflow-x-auto whitespace-pre-wrap"><?php echo htmlspecialchars($footer['html_content']); ?></pre>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?>
                    <p class="text-center text-gray-500">Nessun footer disponibile.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
    <script>
        function toggleFooterCode(id) {
            const element = document.getElementById(id);
            if (element) {
                element.classList.toggle('hidden');
            }
        }

        // Inizializza l'anteprima del footer al caricamento della pagina
        document.addEventListener('DOMContentLoaded', function() {
            // Se c'è un footer in modifica, popola l'anteprima
            const footerHtmlTextarea = document.getElementById('footer_html');
            if (footerHtmlTextarea && footerHtmlTextarea.value) {
                updatePreview('footer_html', 'preview-frame-footer');
            }

            new TomSelect("#destinatari",{
                plugins: ['remove_button'],
                create: true,
                sortField: {
                    field: "text",
                    direction: "asc"
                }
            });
        });
    </script>
</body>
</html>