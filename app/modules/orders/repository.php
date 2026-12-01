<?php
declare(strict_types=1);

const ORDER_STATUSES = ['Aberta', 'Finalizada', 'Cancelada'];
const ORDER_ITEM_TYPES = ['Serviço', 'Produto'];
/** Quantidade máxima de itens em uma ordem de serviço. */
const MAX_ORDER_ITEMS = 30;

const ORDER_DETAILS_SQL = 'SELECT o.*, c.name AS client_name, c.phone AS client_phone, p.name AS pet_name, a.appointment_date, a.appointment_time FROM service_orders o JOIN clients c ON c.id = o.client_id LEFT JOIN pets p ON p.id = o.pet_id LEFT JOIN appointments a ON a.id = o.appointment_id';

/**
 * Somente ordens abertas podem ser editadas; devolve a OS com os itens.
 */
function find_open_order(PDO $pdo, int $id): ?array
{
    $order = fetch_one($pdo, "SELECT * FROM service_orders WHERE id = ? AND status = 'Aberta'", [$id]);
    if ($order === null) {
        return null;
    }
    $order['items'] = order_items($pdo, $id);
    return $order;
}

function order_items(PDO $pdo, int $orderId): array
{
    return fetch_all($pdo, 'SELECT * FROM service_order_items WHERE order_id = ? ORDER BY id', [$orderId]);
}

/**
 * Itens das ordens informadas, agrupados pelo id da ordem.
 *
 * @param list<int> $orderIds
 * @return array<int, list<array<string, mixed>>>
 */
function items_by_order(PDO $pdo, array $orderIds): array
{
    if (!$orderIds) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($orderIds), '?'));
    $grouped = [];
    foreach (fetch_all($pdo, "SELECT * FROM service_order_items WHERE order_id IN ({$placeholders}) ORDER BY id", array_values($orderIds)) as $item) {
        $grouped[(int) $item['order_id']][] = $item;
    }
    return $grouped;
}

function search_orders(PDO $pdo, string $status, string $term): array
{
    $sql = ORDER_DETAILS_SQL . ' WHERE 1 = 1';
    $params = [];
    if ($status !== 'Todas') {
        $sql .= ' AND o.status = ?';
        $params[] = $status;
    }
    if ($term !== '') {
        $pattern = like_pattern($term);
        $number = preg_replace('/^OS\s*/i', '', $term) ?? $term;
        $sql .= " AND (c.name LIKE ? ESCAPE '!' OR p.name LIKE ? ESCAPE '!' OR o.professional LIKE ? ESCAPE '!' OR CAST(o.id AS CHAR) = ?)";
        array_push($params, $pattern, $pattern, $pattern, ltrim($number, '#0'));
    }
    return fetch_all($pdo, $sql . ' ORDER BY o.opened_at DESC, o.id DESC LIMIT 100', $params);
}

function client_orders(PDO $pdo, int $clientId, int $limit): array
{
    return fetch_all($pdo, ORDER_DETAILS_SQL . ' WHERE o.client_id = ? ORDER BY o.opened_at DESC, o.id DESC LIMIT ' . $limit, [$clientId]);
}

/**
 * @return array{open: int, open_total: float, closed: int, closed_total: float}
 */
function order_stats(PDO $pdo, string $start, string $end): array
{
    $open = fetch_one($pdo, "SELECT COUNT(*) AS total, COALESCE(SUM(total), 0) AS amount FROM service_orders WHERE status = 'Aberta'");
    $closed = fetch_one($pdo, "SELECT COUNT(*) AS total, COALESCE(SUM(total), 0) AS amount FROM service_orders WHERE status = 'Finalizada' AND closed_at >= ? AND closed_at < ?", [$start, $end]);
    return [
        'open' => (int) ($open['total'] ?? 0),
        'open_total' => (float) ($open['amount'] ?? 0),
        'closed' => (int) ($closed['total'] ?? 0),
        'closed_total' => (float) ($closed['amount'] ?? 0),
    ];
}

/**
 * Serviços ativos e produtos disponíveis para compor uma OS.
 *
 * @return array{services: list<array<string, mixed>>, products: list<array<string, mixed>>}
 */
function order_catalog(PDO $pdo, array $includedServiceIds = []): array
{
    $servicesSql = 'SELECT id, name, price, cost FROM services WHERE active = 1';
    $params = [];
    if ($includedServiceIds) {
        $placeholders = implode(', ', array_fill(0, count($includedServiceIds), '?'));
        $servicesSql .= " OR id IN ({$placeholders})";
        $params = array_values($includedServiceIds);
    }
    return [
        'services' => fetch_all($pdo, $servicesSql . ' ORDER BY name', $params),
        'products' => fetch_all($pdo, 'SELECT id, name, price, cost, stock FROM products ORDER BY name'),
    ];
}

function order_for_appointment(PDO $pdo, int $appointmentId): ?array
{
    return fetch_one($pdo, 'SELECT id, status FROM service_orders WHERE appointment_id = ?', [$appointmentId]);
}

function order_number(int|string $id): string
{
    return 'OS #' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
}
