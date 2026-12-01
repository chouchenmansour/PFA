<?php
class Notification {
    public static function genererNotification($cnx, $utilisateur_id, $message, $type) {
        $stmt = $cnx->prepare("INSERT INTO notifications (utilisateur_id, message, type, lu, date) VALUES (:utilisateur_id, :message, :type, 0, NOW())");
        return $stmt->execute([
            ':utilisateur_id' => $utilisateur_id,
            ':message' => $message,
            ':type' => $type
        ]);
    }
}
?>
