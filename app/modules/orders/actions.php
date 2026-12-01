<?php
declare(strict_types=1);

/**
 * Cria ou atualiza uma OS aberta com os serviços e produtos informados.
 * Preços e custos são copiados do catálogo no momento da gravação.
 */
function save_order_action(PDO $pdo): never
{
    $id = optional_id('id');
    $clientId = valid_id('client_id', 'o cliente', 'orders');
    $petId = optional_id('pet_id');
    $notes = post_value('notes');
    $existingOrder = null;
    if ($id) {
        $existingOrder = find_open_order($pdo, $id);
        if ($existingOrder === null) {
            action_error('Somente ordens de serviço abertas podem ser editadas.', 'orders');
        }
    }
    if ($existingOrder !== null && $existingOrder['appointment_id'] !== null) {
        $professional = (string) ($existingOrder['professional'] ?? '');
    } else {
        $professionalIdValue = post_value('professional_id');
        $professionalId = optional_id('professional_id');
        if ($professionalIdValue !== '' && $professionalId === null) {
            action_error('Selecione um funcionário cadastrado.', 'orders');
        }
        $staffMember = $professionalId === null ? null : find_staff_member($pdo, $professionalId);
        if ($professionalId !== null && $staffMember === null) {
            action_error('Selecione um funcionário cadastrado.', 'orders');
        }
        $professional = $staffMember === null ? '' : (string) $staffMember['name'];
    }
    if (!within_lengths([$professional, 120], [$notes, 255])) {
        action_error('Um dos campos ultrapassou o tamanho permitido.', 'orders');
    }
    if (find_client($pdo, $clientId) === null) {
        action_error('Cliente não encontrado.', 'orders');
    }
    if ($petId !== null && !pet_belongs_to_client($pdo, $petId, $clientId)) {
        action_error('O pet selecionado não pertence a este cliente.', 'orders');
    }

    $preservedServiceIds = $existingOrder === null
        ? []
        : array_values(array_filter(array_map(
            static fn(array $item): ?int => $item['service_id'] === null ? null : (int) $item['service_id'],
            $existingOrder['items'],
        )));
    $items = posted_order_items($pdo, $preservedServiceIds);
    $hasService = in_array('Serviço', array_column($items, 'item_type'), true);
    if ($hasService && $petId === null) {
        action_error('Selecione o pet que receberá os serviços.', 'orders');
    }
    if ($hasService && $professional === '') {
        action_error('Selecione o funcionário responsável pelos serviços.', 'orders');
    }
    if ($existingOrder !== null && $existingOrder['appointment_id'] !== null) {
        $appointment = fetch_one($pdo, 'SELECT client_id, pet_id, service_id, professional FROM appointments WHERE id = ?', [$existingOrder['appointment_id']]);
        if ($appointment === null
            || (int) $appointment['client_id'] !== $clientId
            || (int) $appointment['pet_id'] !== $petId
            || $appointment['professional'] !== $professional
        ) {
            action_error('Cliente, pet e profissional devem permanecer iguais ao agendamento vinculado.', 'orders');
        }
        $keepsAppointmentService = false;
        foreach ($items as $item) {
            if ($item['item_type'] === 'Serviço' && (int) $item['service_id'] === (int) $appointment['service_id']) {
                $keepsAppointmentService = true;
                break;
            }
        }
        if (!$keepsAppointmentService) {
            action_error('Mantenha na OS o serviço que originou o agendamento.', 'orders');
        }
    }
    $total = round(array_sum(array_column($items, 'subtotal')), 2);
    if ($total > MAX_AMOUNT) {
        action_error('O total da ordem ultrapassou o valor permitido.', 'orders');
    }

    $pdo->beginTransaction();
    if ($id) {
        $locked = fetch_one($pdo, 'SELECT status FROM service_orders WHERE id = ?' . lock_clause($pdo), [$id]);
        if ($locked === null || $locked['status'] !== 'Aberta') {
            $pdo->rollBack();
            action_error('A ordem de serviço já foi atualizada.', 'orders');
        }
        execute($pdo, 'UPDATE service_orders SET client_id = ?, pet_id = ?, professional = ?, notes = ?, total = ? WHERE id = ?', [$clientId, $petId, $professional ?: null, $notes ?: null, $total, $id]);
        execute($pdo, 'DELETE FROM service_order_items WHERE order_id = ?', [$id]);
        $orderId = $id;
    } else {
        execute($pdo, "INSERT INTO service_orders (client_id, pet_id, professional, opened_at, status, notes, total) VALUES (?, ?, ?, ?, 'Aberta', ?, ?)", [$clientId, $petId, $professional ?: null, date('Y-m-d'), $notes ?: null, $total]);
        $orderId = (int) $pdo->lastInsertId();
    }
    foreach ($items as $item) {
        execute(
            $pdo,
            'INSERT INTO service_order_items (order_id, item_type, service_id, product_id, description, quantity, unit_price, unit_cost, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$orderId, $item['item_type'], $item['service_id'], $item['product_id'], $item['description'], $item['quantity'], $item['unit_price'], $item['unit_cost'], $item['subtotal']],
        );
    }
    $pdo->commit();

    set_flash(order_number($orderId) . ($id ? ' atualizada.' : ' aberta com sucesso.'));
    redirect_to('orders');
}

function create_order_from_appointment_action(PDO $pdo): never
{
    $appointmentId = valid_id('id', 'o agendamento', 'schedule');
    $pdo->beginTransaction();
    $appointment = fetch_one(
        $pdo,
        'SELECT a.id, a.client_id, a.pet_id, a.service_id, a.professional, a.status, s.name AS service_name, s.price, s.cost FROM appointments a JOIN services s ON s.id = a.service_id WHERE a.id = ?' . lock_clause($pdo),
        [$appointmentId],
    );
    if ($appointment === null || !in_array($appointment['status'], ['Agendado', 'Em andamento'], true)) {
        $pdo->rollBack();
        action_error('Somente agendamentos ativos podem gerar uma OS.', 'schedule');
    }
    if (staff_member_id_by_name($pdo, (string) $appointment['professional']) === null) {
        $pdo->rollBack();
        action_error('Este agendamento usa um funcionário que não está cadastrado. Edite-o e selecione um funcionário cadastrado antes de gerar a OS.', 'schedule');
    }

    $existing = order_for_appointment($pdo, $appointmentId);
    if ($existing !== null) {
        $pdo->rollBack();
        set_flash('Este agendamento já possui uma OS vinculada.');
        if ($existing['status'] === 'Aberta') {
            redirect_to('orders', ['modal' => 'order', 'id' => $existing['id']]);
        }
        redirect_to('orders', ['q' => '#' . $existing['id']]);
    }

    execute(
        $pdo,
        'INSERT INTO service_orders (appointment_id, client_id, pet_id, professional, opened_at, status, total) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$appointmentId, $appointment['client_id'], $appointment['pet_id'], $appointment['professional'], date('Y-m-d'), 'Aberta', $appointment['price']],
    );
    $orderId = (int) $pdo->lastInsertId();
    $item = order_item(
        'Serviço',
        (int) $appointment['service_id'],
        null,
        ['name' => $appointment['service_name'], 'price' => $appointment['price'], 'cost' => $appointment['cost']],
        1,
    );
    execute(
        $pdo,
        'INSERT INTO service_order_items (order_id, item_type, service_id, product_id, description, quantity, unit_price, unit_cost, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$orderId, $item['item_type'], $item['service_id'], $item['product_id'], $item['description'], $item['quantity'], $item['unit_price'], $item['unit_cost'], $item['subtotal']],
    );
    $pdo->commit();

    set_flash(order_number($orderId) . ' criada com o serviço do agendamento. Você pode incluir produtos antes de finalizar.');
    redirect_to('orders', ['modal' => 'order', 'id' => $orderId]);
}

/**
 * Lê os itens `items[n][item]` ("service:ID" ou "product:ID") e `items[n][quantity]`.
 *
 * @return list<array{item_type: string, service_id: ?int, product_id: ?int, description: string, quantity: int, unit_price: float, unit_cost: float, subtotal: float}>
 */
function posted_order_items(PDO $pdo, array $preservedServiceIds = []): array
{
    $rows = $_POST['items'] ?? [];
    if (!is_array($rows) || count($rows) > MAX_ORDER_ITEMS) {
        action_error('A ordem pode ter no máximo ' . MAX_ORDER_ITEMS . ' itens.', 'orders');
    }

    $items = [];
    foreach ($rows as $row) {
        $reference = is_array($row) && is_string($row['item'] ?? null) ? trim($row['item']) : '';
        if ($reference === '') {
            continue;
        }
        if (preg_match('/^(service|product):([1-9]\d*)$/', $reference, $match) !== 1) {
            action_error('Selecione itens válidos para a ordem de serviço.', 'orders');
        }
        $quantityText = is_string($row['quantity'] ?? null) ? trim($row['quantity']) : '';
        $quantity = filter_var($quantityText, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MAX_QUANTITY]]);
        if ($quantity === false) {
            action_error('Informe uma quantidade válida para cada item.', 'orders');
        }

        $itemId = (int) $match[2];
        if ($match[1] === 'service') {
            $serviceSql = 'SELECT id, name, price, cost FROM services WHERE id = ? AND (active = 1';
            $serviceParams = [$itemId];
            if ($preservedServiceIds) {
                $placeholders = implode(', ', array_fill(0, count($preservedServiceIds), '?'));
                $serviceSql .= " OR id IN ({$placeholders})";
                array_push($serviceParams, ...$preservedServiceIds);
            }
            $service = fetch_one($pdo, $serviceSql . ')', $serviceParams);
            if ($service === null) {
                action_error('Selecione somente serviços ativos.', 'orders');
            }
            $items[] = order_item('Serviço', (int) $service['id'], null, $service, $quantity);
        } else {
            $product = fetch_one($pdo, 'SELECT id, name, price, cost FROM products WHERE id = ?', [$itemId]);
            if ($product === null) {
                action_error('Produto não encontrado.', 'orders');
            }
            $items[] = order_item('Produto', null, (int) $product['id'], $product, $quantity);
        }
    }

    if (!$items) {
        action_error('Adicione ao menos um serviço ou produto à ordem.', 'orders');
    }
    foreach (requested_product_quantities($items) as $productId => $quantity) {
        $stock = (int) fetch_value($pdo, 'SELECT stock FROM products WHERE id = ?', [$productId]);
        if ($quantity > $stock) {
            action_error('Estoque insuficiente para um dos produtos da ordem.', 'orders');
        }
    }
    return $items;
}

function order_item(string $type, ?int $serviceId, ?int $productId, array $catalog, int $quantity): array
{
    return [
        'item_type' => $type,
        'service_id' => $serviceId,
        'product_id' => $productId,
        'description' => truncate_text((string) $catalog['name'], 160),
        'quantity' => $quantity,
        'unit_price' => round((float) $catalog['price'], 2),
        'unit_cost' => round((float) $catalog['cost'], 2),
        'subtotal' => round((float) $catalog['price'] * $quantity, 2),
    ];
}

/**
 * Quantidade total pedida por produto (o mesmo produto pode aparecer em mais de uma linha).
 *
 * @return array<int, int>
 */
function requested_product_quantities(array $items): array
{
    $quantities = [];
    foreach ($items as $item) {
        if ($item['product_id'] !== null) {
            $productId = (int) $item['product_id'];
            $quantities[$productId] = ($quantities[$productId] ?? 0) + (int) $item['quantity'];
        }
    }
    return $quantities;
}

/**
 * Finaliza a OS e registra o recebimento: baixa o estoque dos produtos e lança receita,
 * custos (insumos dos serviços + CMV dos produtos) e comissão em uma única transação.
 */
function close_order_action(PDO $pdo): never
{
    $id = valid_id('id', 'a ordem de serviço', 'orders');
    $pdo->beginTransaction();
    $order = fetch_one($pdo, 'SELECT o.*, c.name AS client_name FROM service_orders o JOIN clients c ON c.id = o.client_id WHERE o.id = ?' . lock_clause($pdo), [$id]);
    if ($order === null || $order['status'] !== 'Aberta') {
        $pdo->rollBack();
        action_error('Somente ordens de serviço abertas podem ser finalizadas.', 'orders');
    }
    $items = order_items($pdo, $id);
    if (!$items) {
        $pdo->rollBack();
        action_error('A ordem de serviço não possui itens.', 'orders');
    }

    foreach (requested_product_quantities($items) as $productId => $quantity) {
        if (execute($pdo, 'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?', [$quantity, $productId, $quantity]) !== 1) {
            $pdo->rollBack();
            action_error('Estoque insuficiente para finalizar a ordem. Ajuste os produtos e tente novamente.', 'orders');
        }
    }

    $revenue = 0.0;
    $cost = 0.0;
    $servicesTotal = 0.0;
    foreach ($items as $item) {
        $revenue += (float) $item['subtotal'];
        $cost += (float) $item['unit_cost'] * (int) $item['quantity'];
        if ($item['item_type'] === 'Serviço') {
            $servicesTotal += (float) $item['subtotal'];
        }
    }

    $today = date('Y-m-d');
    execute($pdo, "UPDATE service_orders SET status = 'Finalizada', closed_at = ?, total = ? WHERE id = ?", [$today, round($revenue, 2), $id]);
    $label = order_number($id);
    record_automatic_transaction($pdo, $today, $label . ' · ' . $order['client_name'], 'Receita', $revenue);
    if ($cost > 0) {
        record_automatic_transaction($pdo, $today, 'Insumos e produtos · ' . $label, 'Custo', $cost);
    }
    if ($servicesTotal > 0) {
        record_automatic_transaction($pdo, $today, 'Comissão · ' . ($order['professional'] ?: 'Equipe') . ' · ' . $label, 'Comissão', $servicesTotal * COMMISSION_RATE);
    }
    if ($order['appointment_id'] !== null) {
        $updated = execute($pdo, "UPDATE appointments SET status = 'Concluído', paid_at = ? WHERE id = ? AND status IN ('Agendado', 'Em andamento') AND paid_at IS NULL", [$today, $order['appointment_id']]);
        if ($updated !== 1) {
            $pdo->rollBack();
            action_error('O agendamento vinculado não está mais disponível para finalização.', 'orders');
        }
    }
    $pdo->commit();

    set_flash($label . ' finalizada. Estoque e financeiro atualizados.');
    redirect_to('orders');
}

function cancel_order_action(PDO $pdo): never
{
    $id = valid_id('id', 'a ordem de serviço', 'orders');
    $pdo->beginTransaction();
    $order = fetch_one($pdo, 'SELECT id, appointment_id, status FROM service_orders WHERE id = ?' . lock_clause($pdo), [$id]);
    if ($order === null || $order['status'] !== 'Aberta') {
        $pdo->rollBack();
        action_error('Somente ordens de serviço abertas podem ser canceladas.', 'orders');
    }
    execute($pdo, "UPDATE service_orders SET status = 'Cancelada', closed_at = ? WHERE id = ? AND status = 'Aberta'", [date('Y-m-d'), $id]);
    if ($order['appointment_id'] !== null) {
        $updated = execute($pdo, "UPDATE appointments SET status = 'Cancelado' WHERE id = ? AND status IN ('Agendado', 'Em andamento') AND paid_at IS NULL", [$order['appointment_id']]);
        if ($updated !== 1) {
            $pdo->rollBack();
            action_error('O agendamento vinculado não está mais disponível para cancelamento.', 'orders');
        }
    }
    $pdo->commit();

    set_flash(order_number($id) . ' cancelada.' . ($order['appointment_id'] !== null ? ' O agendamento também foi cancelado.' : ''));
    redirect_to('orders');
}
