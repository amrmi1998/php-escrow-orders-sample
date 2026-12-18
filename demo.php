<?php
declare(strict_types=1);
// CLI walkthrough: php demo.php  (needs schema.sql imported + DB_* env vars)
require __DIR__ . '/src/Database.php';
require __DIR__ . '/src/OrderService.php';

$db = Database::pdo();
$orders = new OrderService($db);

$db->exec("INSERT IGNORE INTO users (id, name, email, role)
           VALUES (1, 'Demo Client', 'client@example.com', 'client'),
                  (2, 'Demo Provider', 'provider@example.com', 'provider')");

$id = $orders->createOrder(1, 'Shopify starter store', 249900, 125000); // minor units
echo "Order #{$id}: {$orders->get($id)['status']}\n";

$orders->confirmDeposit($id, 2);
echo "After deposit: {$orders->get($id)['status']}\n";

$orders->deliver($id, 2);
echo "After delivery: {$orders->get($id)['status']}\n";

$orders->requestRevision($id, 1, 'Please adjust the hero banner');
$orders->deliver($id, 2);
$orders->approveAndRelease($id, 1);
echo "Final: {$orders->get($id)['status']} (funds released)\n";
