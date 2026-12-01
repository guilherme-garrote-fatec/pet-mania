<?php
declare(strict_types=1);

function render_orders(PDO $pdo, array $user): string
{
    $query = query_value('q');
    $statuses = ['Todas', ...ORDER_STATUSES];
    $status = query_choice('status', $statuses, 'Todas');
    $orders = search_orders($pdo, $status, $query);
    $items = items_by_order($pdo, array_map(static fn(array $order): int => (int) $order['id'], $orders));
    $stats = order_stats($pdo, date('Y-m-01'), date('Y-m-01', strtotime('first day of next month')));
    ob_start();
    ?>
    <div class="page-header">
      <div>
        <span>ATENDIMENTO</span>
        <h1>Ordens de Serviço</h1>
        <p>Reúna serviços e produtos do cliente em uma única comanda.</p>
      </div>
      <a class="button button--primary" href="<?= e(page_url('orders', ['modal' => 'order'])) ?>">
        <?= icon('plus', 17) ?>Nova OS
      </a>
    </div>

    <section class="stats-grid stats-grid--three">
      <?= stat_card('clipboard', 'gold', 'OS abertas', (string) $stats['open'], money($stats['open_total']) . ' a receber') ?>
      <?= stat_card('check', 'green', 'Finalizadas no mês', (string) $stats['closed'], 'Pagas e lançadas no financeiro') ?>
      <?= stat_card('wallet', 'blue', 'Faturamento das OS', money($stats['closed_total']), 'Mês corrente') ?>
    </section>

    <form method="get" class="toolbar">
      <input type="hidden" name="page" value="orders">
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <label class="search-box"><?= icon('search', 17) ?><input type="search" name="q" value="<?= e($query) ?>" placeholder="Buscar cliente, pet, profissional ou nº da OS..."></label>
      <div class="segmented">
        <?php foreach ($statuses as $option): ?>
          <a class="<?= $status === $option ? 'active' : '' ?>" href="<?= e(page_url('orders', ['status' => $option, 'q' => $query])) ?>"><?= e($option) ?></a>
        <?php endforeach; ?>
      </div>
    </form>

    <section class="order-list">
      <?php if (!$orders): ?>
        <article class="panel empty-panel">
          <div class="table-empty" style="grid-column:span 1">
            <?= icon('paw', 25) ?>
            <strong>Nenhum registro encontrado</strong>
            <span>Abra uma ordem de serviço para o cliente.</span>
          </div>
        </article>
      <?php endif; ?>
      <?php foreach ($orders as $order): ?>
        <?= render_order_card($order, $items[(int) $order['id']] ?? []) ?>
      <?php endforeach; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

function order_status_class(string $status): string
{
    return match ($status) {
        'Aberta' => 'scheduled',
        'Finalizada' => 'complete',
        'Cancelada' => 'cancelled',
        default => 'muted',
    };
}

function render_order_card(array $order, array $items): string
{
    $open = $order['status'] === 'Aberta';
    $label = order_number($order['id']);
    ob_start();
    ?>
    <article class="panel order-card" id="os-<?= e($order['id']) ?>">
      <header class="order-card-head">
        <div>
          <span class="order-number"><?= e($label) ?></span>
          <strong><?= e($order['client_name']) ?><?= $order['pet_name'] ? ' · ' . e($order['pet_name']) : '' ?></strong>
          <small>
            Aberta em <?= e(date_br($order['opened_at'])) ?>
            <?= $order['professional'] ? ' · Profissional: ' . e($order['professional']) : '' ?>
            <?= $order['closed_at'] && !$open ? ' · ' . e($order['status']) . ' em ' . e(date_br($order['closed_at'])) : '' ?>
            <?php if ($order['appointment_id'] !== null): ?>
              · <a class="order-appointment-link" href="<?= e(page_url('schedule', ['date' => $order['appointment_date']]) . '#appointment-' . $order['appointment_id']) ?>">Agendamento de <?= e(date_br($order['appointment_date'])) ?> às <?= e(short_time($order['appointment_time'])) ?></a>
            <?php endif; ?>
          </small>
        </div>
        <span class="status-badge status-badge--<?= e(order_status_class($order['status'])) ?>"><?= e($order['status']) ?></span>
      </header>

      <div class="order-items">
        <div class="order-item order-item--head">
          <span>Tipo</span><span>Descrição</span><span>Qtd.</span><span>Unitário</span><span>Subtotal</span>
        </div>
        <?php foreach ($items as $item): ?>
          <div class="order-item">
            <span><i class="item-type item-type--<?= $item['item_type'] === 'Serviço' ? 'service' : 'product' ?>"><?= e($item['item_type']) ?></i></span>
            <span><?= e($item['description']) ?></span>
            <span><?= e($item['quantity']) ?></span>
            <span><?= e(money($item['unit_price'])) ?></span>
            <span><strong><?= e(money($item['subtotal'])) ?></strong></span>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($order['notes']): ?>
        <p class="order-notes"><?= icon('edit', 13) ?> <?= e($order['notes']) ?></p>
      <?php endif; ?>

      <footer class="order-card-foot">
        <div class="order-total"><span>Total da OS</span><strong><?= e(money($order['total'])) ?></strong></div>
        <?php if ($open): ?>
          <div class="row-actions">
            <a class="button button--secondary" href="<?= e(page_url('orders', ['modal' => 'order', 'id' => $order['id']])) ?>"><?= icon('edit', 14) ?> Editar</a>
            <?= post_button('cancel_order', 'orders', icon('close', 14) . ' Cancelar', 'button button--secondary', ['id' => (string) $order['id']], 'Cancelar a ' . $label . '?') ?>
            <?= post_button('close_order', 'orders', icon('check', 14) . ' Finalizar e receber', 'button button--primary', ['id' => (string) $order['id']], 'Confirmar o recebimento de ' . money($order['total']) . '? O estoque será baixado e o financeiro atualizado.') ?>
          </div>
        <?php endif; ?>
      </footer>
    </article>
    <?php
    return (string) ob_get_clean();
}

function render_order_form(PDO $pdo, ?array $record): string
{
    $clients = all_clients($pdo);
    $pets = all_pets($pdo);
    $items = $record['items'] ?? [];
    $includedServiceIds = array_values(array_filter(array_map(
        static fn(array $item): ?int => $item['service_id'] === null ? null : (int) $item['service_id'],
        $items,
    )));
    $catalog = order_catalog($pdo, $includedServiceIds);
    $selectedClient = (string) ($record['client_id'] ?? query_value('client'));
    $appointmentLinked = $record !== null && $record['appointment_id'] !== null;
    $professional = (string) ($record['professional'] ?? '');
    $staffMemberId = $professional === '' ? null : staff_member_id_by_name($pdo, $professional);
    ob_start();
    ?>
    <div class="form-grid">
      <label class="field">
        <span>Cliente <b>*</b></span>
        <select name="client_id" required data-client-select<?= $appointmentLinked ? ' disabled' : '' ?>>
          <option value="">Selecione</option>
          <?= select_options(array_column($clients, 'name', 'id'), $selectedClient) ?>
        </select>
        <?php if ($appointmentLinked): ?><input type="hidden" name="client_id" value="<?= e($record['client_id']) ?>"><?php endif; ?>
      </label>
      <label class="field">
        <span>Pet atendido</span>
        <select name="pet_id" data-pet-select<?= $appointmentLinked ? ' disabled' : '' ?>>
          <option value="">Sem pet (somente produtos)</option>
          <?php foreach ($pets as $pet): ?>
            <option value="<?= e($pet['id']) ?>" data-client="<?= e($pet['client_id']) ?>"<?= (string) ($record['pet_id'] ?? '') === (string) $pet['id'] ? ' selected' : '' ?>><?= e($pet['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($appointmentLinked): ?><input type="hidden" name="pet_id" value="<?= e($record['pet_id']) ?>"><?php endif; ?>
      </label>
    </div>
    <label class="field">
      <span>Funcionário responsável (obrigatório quando houver serviço)</span>
      <?php if ($appointmentLinked): ?>
        <select name="professional_id" disabled>
          <?php if ($staffMemberId === null): ?>
            <option value="" selected><?= e($professional) ?> · não cadastrado</option>
          <?php else: ?>
            <?= staff_member_options($pdo, $professional) ?>
          <?php endif; ?>
        </select>
      <?php else: ?>
        <select name="professional_id">
          <option value=""<?= $staffMemberId === null ? ' selected' : '' ?>>Selecione um funcionário</option>
          <?= staff_member_options($pdo, $professional) ?>
        </select>
      <?php endif; ?>
    </label>
    <?php if ($appointmentLinked): ?><p class="muted">Cliente, pet e funcionário vêm do agendamento e não podem ser alterados nesta OS.</p><?php endif; ?>

    <div class="form-section-title form-section-title--split">
      <span>Serviços e produtos</span>
      <button class="button button--secondary button--small" type="button" data-add-row="item">
        <?= icon('plus', 14) ?>Adicionar item
      </button>
    </div>
    <div class="repeat-list" data-rows="item" data-order-items>
      <?php foreach ($items as $index => $item): ?>
        <?= render_order_item_fields((string) $index, $catalog, $item) ?>
      <?php endforeach; ?>
      <?php if (!$items): ?>
        <?= render_order_item_fields('0', $catalog, null) ?>
      <?php endif; ?>
    </div>
    <template data-row-template="item"><?= render_order_item_fields('__INDEX__', $catalog, null) ?></template>

    <label class="field">
      <span>Observações</span>
      <input name="notes" value="<?= e($record['notes'] ?? '') ?>" maxlength="255" placeholder="Ex.: cliente aguarda na loja">
    </label>
    <div class="sale-total">
      <span>Total estimado da OS</span>
      <strong data-order-total>R$ 0,00</strong>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Linha de item da OS: um select com serviços e produtos (valor "service:ID"/"product:ID") e a quantidade.
 */
function render_order_item_fields(string $index, array $catalog, ?array $item): string
{
    $selected = '';
    if ($item !== null) {
        $selected = $item['service_id'] !== null ? 'service:' . $item['service_id'] : 'product:' . $item['product_id'];
    }
    ob_start();
    ?>
    <div class="repeat-row repeat-row--inline" data-row>
      <label class="field">
        <span>Item</span>
        <select name="items[<?= e($index) ?>][item]" data-order-item>
          <option value="">Selecione um serviço ou produto</option>
          <optgroup label="Serviços">
            <?php foreach ($catalog['services'] as $service): ?>
              <?php $value = 'service:' . $service['id']; ?>
              <option value="<?= e($value) ?>" data-price="<?= e($service['price']) ?>"<?= $selected === $value ? ' selected' : '' ?>><?= e($service['name']) ?> · <?= e(money($service['price'])) ?></option>
            <?php endforeach; ?>
          </optgroup>
          <optgroup label="Produtos">
            <?php foreach ($catalog['products'] as $product): ?>
              <?php $value = 'product:' . $product['id']; ?>
              <option value="<?= e($value) ?>" data-price="<?= e($product['price']) ?>" data-stock="<?= e($product['stock']) ?>"<?= $selected === $value ? ' selected' : '' ?><?= (int) $product['stock'] < 1 && $selected !== $value ? ' disabled' : '' ?>><?= e($product['name']) ?> · <?= e(money($product['price'])) ?> · <?= e($product['stock']) ?> em estoque</option>
            <?php endforeach; ?>
          </optgroup>
        </select>
      </label>
      <label class="field field--quantity">
        <span>Qtd.</span>
        <input type="number" name="items[<?= e($index) ?>][quantity]" value="<?= e($item['quantity'] ?? 1) ?>" min="1" step="1" data-order-quantity>
      </label>
      <button class="icon-button" type="button" title="Remover item" aria-label="Remover item" data-remove-row><?= icon('close', 15) ?></button>
    </div>
    <?php
    return (string) ob_get_clean();
}
