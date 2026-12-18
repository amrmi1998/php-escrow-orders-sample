<?php
declare(strict_types=1);

/**
 * Escrow order state machine (educational sample).
 *
 * Money rule: funds are released ONLY on the delivered -> approved
 * transition, which only the client can trigger. Every transition is
 * validated against TRANSITIONS and written to the audit log.
 */
final class OrderService
{
    private const TRANSITIONS = [
        'pending_deposit'    => ['in_progress', 'cancelled'],
        'in_progress'        => ['delivered', 'cancelled'],
        'delivered'          => ['approved', 'revision_requested'],
        'revision_requested' => ['delivered', 'cancelled'],
        'approved'           => [],
        'cancelled'          => [],
    ];

    public function __construct(private PDO $db) {}

    public function createOrder(int $clientId, string $title, int $totalMinor, int $depositMinor): int
    {
        if ($totalMinor <= 0 || $depositMinor <= 0 || $depositMinor > $totalMinor) {
            throw new InvalidArgumentException('Invalid amounts');
        }
        $stmt = $this->db->prepare(
            'INSERT INTO orders (client_id, title, total_minor, deposit_minor)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$clientId, $title, $totalMinor, $depositMinor]);
        $id = (int) $this->db->lastInsertId();
        $this->log($id, $clientId, null, 'pending_deposit', 'Order created');
        return $id;
    }

    /** Deposit received -> work may start. */
    public function confirmDeposit(int $orderId, int $actorId): void
    {
        $this->transition($orderId, $actorId, 'in_progress', 'Deposit confirmed, held in escrow');
    }

    public function deliver(int $orderId, int $actorId): void
    {
        $this->transition($orderId, $actorId, 'delivered', 'Work delivered for review');
    }

    /** Client approval -> escrowed funds released to provider. */
    public function approveAndRelease(int $orderId, int $clientId): void
    {
        $order = $this->get($orderId);
        if ((int) $order['client_id'] !== $clientId) {
            throw new DomainException('Only the client can approve and release funds');
        }
        $this->transition($orderId, $clientId, 'approved', 'Client approved — funds released');
    }

    public function requestRevision(int $orderId, int $clientId, string $note): void
    {
        $this->transition($orderId, $clientId, 'revision_requested', $note);
    }

    public function cancel(int $orderId, int $actorId, string $note): void
    {
        $this->transition($orderId, $actorId, 'cancelled', $note);
    }

    public function get(int $orderId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            throw new DomainException("Order {$orderId} not found");
        }
        return $order;
    }

    private function transition(int $orderId, int $actorId, string $to, string $note): void
    {
        $this->db->beginTransaction();
        try {
            // Lock the row so two transitions can't race.
            $stmt = $this->db->prepare('SELECT status FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$orderId]);
            $from = $stmt->fetchColumn();
            if ($from === false) {
                throw new DomainException("Order {$orderId} not found");
            }
            if (!in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
                throw new DomainException("Invalid transition {$from} -> {$to}");
            }
            $this->db->prepare('UPDATE orders SET status = ? WHERE id = ?')
                     ->execute([$to, $orderId]);
            $this->log($orderId, $actorId, $from, $to, $note);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function log(int $orderId, ?int $actorId, ?string $from, string $to, string $note): void
    {
        $this->db->prepare(
            'INSERT INTO order_events (order_id, actor_id, from_status, to_status, note)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$orderId, $actorId, $from, $to, $note]);
    }
}
