<?php
require_once 'pwtest1.php';
$emailId = $GET['id'] ?? '';
if ($emailId) {
$mysqli = connectDB();
$sql = "UPDATE email_statistics SET opens = opens + 1 WHERE email_id = ?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("s", $emailId);
$stmt->execute();
$mysqli->close();
}
// Invia un'immagine trasparente 1x1
header('Content-Type: image/gif');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');