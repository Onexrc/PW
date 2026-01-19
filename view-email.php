<?php
// Attiva l'output buffering all'inizio dello script
ob_start();

// Abilita la visualizzazione degli errori per il debug
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Funzione per connettersi al database
function connectDB() {
    $mysqli = new mysqli("localhost", "DB", "pass", "user");
    if ($mysqli->connect_error) {
        die("Connessione al database fallita: " . $mysqli->connect_error);
    }
    return $mysqli;
}

// Recupera l'ID dell'email dal parametro di query
if (!isset($_GET['id']) || empty($_GET['id'])) {
    die("ID dell'email non fornito.");
}
$id = $_GET['id'];

// Connessione al database
$mysqli = connectDB();

// Recupera i dettagli dell'email dal database
$sql = "SELECT id, recipient, subject, body, footer FROM emails WHERE id = ?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("s", $id);
$stmt->execute();
$result = $stmt->get_result();
$email = $result->fetch_assoc();
$stmt->close();
$mysqli->close();

// Verifica se l'email esiste
if (!$email) {
    die("Email non trovata.");
}

// Imposta l'header Content-Type appropriato
header("Content-Type: text/html; charset=UTF-8");

// Visualizza il contenuto dell'email
echo "<!DOCTYPE html>
<html lang='it'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>" . htmlspecialchars($email['subject']) . "</title>
</head>
<body>
    " . $email['body'] . "
    " . $email['footer'] . "
</body>
</html>";

// Invia l'output al browser
ob_end_flush();
?>