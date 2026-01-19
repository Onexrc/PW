<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'pwtest1.php';

function logError($message) {
    error_log(date('Y-m-d H:i:s') . ' - ' . $message . "\n", 3, __DIR__ . '/debug.log');
}

try {
    $emailId = $_GET['id'] ?? '';
    $encodedUrl = $_GET['url'] ?? '';

    logError("1. URL originale ricevuto: " . $encodedUrl);
    
    // Decodifica l'URL
    $decodedUrl = urldecode($encodedUrl);
    logError("2. Dopo urldecode: " . $decodedUrl);
    
    // Rimuovi &amp; ripetutamente
    while (strpos($decodedUrl, '&amp;') !== false) {
        $decodedUrl = str_replace('&amp;', '&', $decodedUrl);
    }
    logError("3. Dopo rimozione &amp;: " . $decodedUrl);
    
    // Pulisci l'URL
    $cleanedUrl = cleanUrl($decodedUrl);
    
    logError("4. Dopo cleanUrl: " . $cleanedUrl);

    // Verifica se ci sono ancora &amp; nell'URL
    if (strpos($cleanedUrl, '&amp;') !== false) {
        logError("ATTENZIONE: &amp; ancora presente dopo la pulizia!");
    }

    if ($emailId && $encodedUrl) {
        $mysqli = connectDB();
        $sql = "UPDATE email_statistics SET clicks = clicks + 1 WHERE email_id = ?";
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param("s", $emailId);
        $stmt->execute();
        $mysqli->close();
        logError("5. Statistiche di click aggiornate per l'email ID: " . $emailId);
    }

    // Verifica se l'URL è valido
    if (filter_var($cleanedUrl, FILTER_VALIDATE_URL)) {
        logError("6. URL valido, reindirizzamento a: " . $cleanedUrl);
        
        // Tenta il reindirizzamento PHP
        header("Location: " . $cleanedUrl);
        
        // Aggiungi il reindirizzamento JavaScript come fallback
        echo "<!DOCTYPE html>
        <html>
        <head>
            <title>Reindirizzamento</title>
            <meta http-equiv='refresh' content='0;url=" . htmlspecialchars($cleanedUrl, ENT_QUOTES) . "'>
        </head>
        <body>
            <p>Se non vieni reindirizzato automaticamente, 
               <a href='" . htmlspecialchars($cleanedUrl, ENT_QUOTES) . "'>clicca qui</a>.</p>
            <script>
                window.location.href = '" . htmlspecialchars($cleanedUrl, ENT_QUOTES) . "';
            </script>
        </body>
        </html>";
        logError("7. Pagina di reindirizzamento HTML generata");
        exit;
    } else {
        logError("ERRORE: URL non valido dopo la pulizia: " . $cleanedUrl);
        throw new Exception("URL non valido");
    }
} catch (Exception $e) {
    logError("ERRORE: " . $e->getMessage());
    // Reindirizza a una pagina di errore
    header("Location: https://adinnovate.net/error.php");
    exit;
}