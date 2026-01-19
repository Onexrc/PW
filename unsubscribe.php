<?php
// Abilita la visualizzazione degli errori
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Funzione di logging personalizzata
function debug_log($message) {
    error_log(date("Y-m-d H:i:s") . " - Debug: $message\n", 3, __DIR__ . "/debug.log");
}

// Connessione al database
function connectDB() {
    $host = "localhost";
    $username = "iatechuk_adinnovate";
    $password = "Alex221180@@";
    $database = "iatechuk_adinnovate";

    $mysqli = new mysqli($host, $username, $password, $database);
    if ($mysqli->connect_errno) {
        debug_log("Failed to connect to MySQL: " . $mysqli->connect_error);
        throw new Exception("Failed to connect to MySQL: " . $mysqli->connect_error);
    }
    return $mysqli;
}

function unsubscribeUser($token) {
    $mysqli = connectDB();

    try {
        // Aggiorna lo stato dell'utente a "disiscritto" (is_subscribed = 0) invece di eliminarlo
        $sql_update = "UPDATE rubrica SET is_subscribed = 0 WHERE unsubscribe_token = ?";
        $stmt_update = $mysqli->prepare($sql_update);
        if ($stmt_update === false) {
            throw new Exception("Impossibile preparare la richiesta: " . $mysqli->error);
        }
        $stmt_update->bind_param("s", $token);
        
        if (!$stmt_update->execute()) {
            throw new Exception("Impossibile eseguire la richiesta: " . $stmt_update->error);
        }

        // Verifica se l'utente è stato effettivamente aggiornato
        if ($stmt_update->affected_rows == 0) {
            // Se affected_rows è 0, significa che il token non è stato trovato.
            throw new Exception("Token non valido o utente già cancellato.");
        }

        $stmt_update->close();
        $mysqli->close();
        return true;
    } catch (Exception $e) {
        $mysqli->close();
        // Rilancia l'eccezione per gestirla nel blocco chiamante
        throw $e;
    }
}

$message = '';

if (isset($_GET['token'])) {
    $token = $_GET['token'];
    try {
        unsubscribeUser($token);
        $message = "Ti sei cancellato con successo dalla nostra mailing list.";
    } catch (Exception $e) {
        $message = "Si è verificato un errore: " . $e->getMessage();
        debug_log("Unsubscribe error: " . $e->getMessage());
    }
} else {
    $message = "Token di cancellazione non valido.";
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cancellazione dalla mailing list</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center">
    <div class="max-w-md w-full space-y-8 p-8 bg-white shadow-lg rounded-lg">
        <h2 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
            Cancellazione dalla mailing list
        </h2>
        <p class="mt-2 text-center text-sm text-gray-600">
            <?php echo $message; ?>
        </p>
    </div>
</body>
</html>