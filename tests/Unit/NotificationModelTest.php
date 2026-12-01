<?php
declare(strict_types=1);

namespace SahtekTests\Unit;

use SahtekTests\Support\DatabaseTestCase;

/**
 * Scénario U-NOTIF : notifications utilisateur
 */
final class NotificationModelTest extends DatabaseTestCase
{
    public function testGenererNotificationPersistsUnreadRow(): void
    {
        $this->assertTrue(\Notification::genererNotification(
            $this->db,
            2,
            'Nouveau message test',
            'INFO'
        ));

        $row = $this->db->query('SELECT * FROM notifications WHERE utilisateur_id = 2 ORDER BY id DESC LIMIT 1')->fetch();
        $this->assertSame('Nouveau message test', $row['message']);
        $this->assertSame('INFO', $row['type']);
        $this->assertSame(0, (int) $row['lu']);
    }

    public function testMultipleNotificationsForSameUser(): void
    {
        \Notification::genererNotification($this->db, 1, 'A', 'TYPE_A');
        \Notification::genererNotification($this->db, 1, 'B', 'TYPE_B');

        $count = (int) $this->db->query('SELECT COUNT(*) FROM notifications WHERE utilisateur_id = 1')->fetchColumn();
        $this->assertGreaterThanOrEqual(2, $count);
    }
}
