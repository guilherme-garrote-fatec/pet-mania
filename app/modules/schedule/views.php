<?php
declare(strict_types=1);

function render_schedule(PDO $pdo, array $user): string
{
    $date = query_date('date', date('Y-m-d'));
    $query = query_value('q');
    $statuses = ['Todos', ...APPOINTMENT_STATUSES];
    $status = query_choice('status', $statuses, 'Todos');
    $rows = day_appointments($pdo, $date, $status, $query);
    $previous = date('Y-m-d', strtotime($date . ' -1 day'));
    $next = date('Y-m-d', strtotime($date . ' +1 day'));
    ob_start();
    ?>
    <div class="page-header">
      <div>
        <span>ROTINA DO PET SHOP</span>
        <h1>Agenda</h1>
        <p>Acompanhe e organize todos os atendimentos.</p>
      </div>
      <a class="button button--primary" href="<?= e(page_url('schedule', ['modal' => 'appointment', 'date' => $date])) ?>">
        <?= icon('plus', 17) ?>Novo agendamento
      </a>
    </div>
    <form method="get" class="toolbar">
      <input type="hidden" name="page" value="schedule">
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <label class="search-box"><?= icon('search', 17) ?><input type="search" name="q" value="<?= e($query) ?>" placeholder="Buscar pet, tutor ou serviço..."></label>
      <div class="segmented">
        <?php foreach (['Todos', 'Agendado', 'Em andamento', 'Concluído'] as $option): ?>
          <a
            class="<?= $status === $option ? 'active' : '' ?>"
            href="<?= e(page_url('schedule', ['date' => $date, 'status' => $option, 'q' => $query])) ?>"
          ><?= e($option) ?></a>
        <?php endforeach; ?>
      </div>
    </form>
    <article class="panel schedule-panel">
      <div class="date-nav">
        <a class="icon-button" href="<?= e(page_url('schedule', ['date' => $previous, 'status' => $status, 'q' => $query])) ?>" aria-label="Dia anterior">‹</a>
        <label>
          <?= icon('calendar', 17) ?>
          <input type="date" value="<?= e($date) ?>" data-date-navigation>
        </label>
        <a class="icon-button" href="<?= e(page_url('schedule', ['date' => $next, 'status' => $status, 'q' => $query])) ?>" aria-label="Próximo dia">›</a>
        <span><?= count($rows) ?> atendimento(s)</span>
      </div>
      <div class="appointment-list">
      <?php if (!$rows): ?>
        <div class="table-empty" style="grid-column:span 1">
          <?= icon('paw', 25) ?>
          <strong>Nenhum registro encontrado</strong>
          <span>Tente mudar a data ou os filtros da agenda.</span>
        </div>
      <?php endif; ?>
      <?php foreach ($rows as $item): ?>
        <div class="appointment-card" id="appointment-<?= e($item['id']) ?>">
          <div class="appointment-time">
            <strong><?= e(short_time($item['appointment_time'])) ?></strong>
            <span><?= e($item['duration']) ?> min</span>
          </div>
          <div class="appointment-line"></div>
          <span class="pet-avatar pet-avatar--large"><?= icon('paw', 20) ?></span>
          <div class="appointment-main">
            <strong><?= e($item['pet_name']) ?><small><?= e($item['breed']) ?></small></strong>
            <span><?= e($item['client_name']) ?> · <?= e($item['service_name']) ?> · <?= e(money($item['service_price'])) ?></span>
            <?php if ($item['status'] === 'Concluído'): ?>
              <small class="appointment-payment-status">
                <?= $item['paid_at'] !== null ? 'Pago em ' . e(date_br($item['paid_at'])) : 'Pagamento pendente' ?>
              </small>
            <?php endif; ?>
          </div>
          <div class="professional">
            <span class="avatar avatar--small"><?= e(text_prefix($item['professional'], 2)) ?></span>
            <?= e($item['professional']) ?>
          </div>
          <span class="status-badge status-badge--<?= e(status_class($item['status'])) ?>"><?= e($item['status']) ?></span>
          <div class="row-actions">
            <?php if ($item['service_order_id'] !== null): ?>
              <?php
              $orderLink = $item['service_order_status'] === 'Aberta'
                  ? page_url('orders', ['modal' => 'order', 'id' => $item['service_order_id']])
                  : page_url('orders', ['q' => '#' . $item['service_order_id']]) . '#os-' . $item['service_order_id'];
              ?>
              <a class="button button--secondary appointment-action-button" href="<?= e($orderLink) ?>">
                <?= icon('clipboard', 15) ?><?= $item['service_order_status'] === 'Aberta' ? 'Abrir' : 'Ver' ?> <?= e(order_number($item['service_order_id'])) ?>
              </a>
            <?php else: ?>
              <?php if ($item['status'] === 'Agendado' || $item['status'] === 'Em andamento'): ?>
                <?= post_button('create_order_from_appointment', 'schedule', icon('clipboard', 15) . 'Criar OS', 'button button--secondary appointment-action-button', ['id' => (string) $item['id']], 'Criar uma OS com o serviço deste agendamento? Depois, os ajustes e o recebimento serão feitos pela OS.') ?>
                <form method="post" class="inline-form" data-confirm="Concluir este atendimento? O financeiro será atualizado após o pagamento.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="complete_appointment">
                  <input type="hidden" name="_page" value="schedule">
                  <input type="hidden" name="id" value="<?= e($item['id']) ?>">
                  <button class="button button--secondary appointment-action-button" type="submit" title="Concluir atendimento"><?= icon('check', 15) ?>Concluir</button>
                </form>
              <?php endif; ?>
              <?php if ($item['status'] === 'Concluído' && $item['paid_at'] === null): ?>
                <form method="post" class="inline-form" data-confirm="Confirmar o recebimento de <?= e(money($item['service_price'])) ?> e lançar receita, custos e comissão no financeiro?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="pay_appointment">
                  <input type="hidden" name="_page" value="schedule">
                  <input type="hidden" name="id" value="<?= e($item['id']) ?>">
                  <button class="button button--secondary appointment-action-button" type="submit">Marcar pago</button>
                </form>
              <?php endif; ?>
              <?php if ($item['status'] === 'Agendado'): ?>
                <a class="icon-button" title="Editar" href="<?= e(page_url('schedule', ['modal' => 'appointment', 'id' => $item['id'], 'date' => $date])) ?>">
                  <?= icon('edit', 15) ?>
                </a>
                <form method="post" class="inline-form" data-confirm="Cancelar este agendamento?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="cancel_appointment">
                  <input type="hidden" name="_page" value="schedule">
                  <input type="hidden" name="id" value="<?= e($item['id']) ?>">
                  <button class="icon-button" type="submit"><?= icon('close', 16) ?></button>
                </form>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
      </div>
    </article>
    <?php
    return (string) ob_get_clean();
}

function render_appointment_form(PDO $pdo, ?array $record): string
{
    $clients = all_clients($pdo);
    $pets = all_pets($pdo);
    $services = active_services($pdo);
    $date = $record['appointment_date'] ?? query_date('date', date('Y-m-d'));
    ob_start();
    ?>
    <div class="form-grid">
      <label class="field">
        <span>Cliente <b>*</b></span>
        <select name="client_id" required data-client-select>
          <option value="">Selecione</option>
          <?php foreach ($clients as $client): ?>
            <option value="<?= e($client['id']) ?>"<?= (string) ($record['client_id'] ?? '') === (string) $client['id'] ? ' selected' : '' ?>>
              <?= e($client['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">
        <span>Pet <b>*</b></span>
        <select name="pet_id" required data-pet-select>
          <option value="">Selecione</option>
          <?php foreach ($pets as $pet): ?>
            <option
              value="<?= e($pet['id']) ?>"
              data-client="<?= e($pet['client_id']) ?>"
              <?= (string) ($record['pet_id'] ?? '') === (string) $pet['id'] ? 'selected' : '' ?>
            ><?= e($pet['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
    <label class="field">
      <span>Serviço <b>*</b></span>
      <select name="service_id" required>
        <option value="">Selecione o serviço</option>
        <?php foreach ($services as $service): ?>
          <option value="<?= e($service['id']) ?>"<?= (string) ($record['service_id'] ?? '') === (string) $service['id'] ? ' selected' : '' ?>>
            <?= e($service['name']) ?> · <?= e(money($service['price'])) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <div class="form-grid"><label class="field"><span>Data <b>*</b></span><input type="date" name="date" value="<?= e($date) ?>" required></label><label class="field"><span>Horário <b>*</b></span><input type="time" name="time" value="<?= e(short_time($record['appointment_time'] ?? '')) ?>" required></label></div>
    <label class="field">
      <span>Funcionário <b>*</b></span>
      <select name="professional_id" required>
        <option value="" disabled<?= empty($record['professional']) || staff_member_id_by_name($pdo, (string) $record['professional']) === null ? ' selected' : '' ?>>Selecione um funcionário</option>
        <?= staff_member_options($pdo, (string) ($record['professional'] ?? '')) ?>
      </select>
    </label>
    <?php
    return (string) ob_get_clean();
}
