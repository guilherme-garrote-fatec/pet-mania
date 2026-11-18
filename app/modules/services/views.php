<?php
declare(strict_types=1);

function render_services(PDO $pdo, array $user): string
{
    $services = all_services($pdo);
    ob_start();
    ?>
    <div class="page-header">
      <div>
        <span>CUIDADO E BEM-ESTAR</span>
        <h1>Serviços</h1>
        <p>Configure os cuidados oferecidos pela Pet Mania.</p>
      </div>
      <a class="button button--primary" href="<?= e(page_url('services', ['modal' => 'service'])) ?>">
        <?= icon('plus', 17) ?>Novo serviço
      </a>
    </div>
    <div class="service-grid">
      <?php if (!$services): ?>
        <article class="panel empty-panel">
          <div class="table-empty" style="grid-column:span 1">
            <?= icon('paw', 25) ?>
            <strong>Nenhum registro encontrado</strong>
            <span>Cadastre o primeiro serviço.</span>
          </div>
        </article>
      <?php endif; ?>
      <?php foreach ($services as $index => $item): ?>
        <?php $active = (int) $item['active'] === 1; ?>
        <article class="service-card<?= $active ? '' : ' service-card--inactive' ?>">
          <div class="service-card-head">
            <span><?= icon($index % 2 ? 'scissors' : 'paw', 21) ?></span>
            <span class="status-badge status-badge--<?= $active ? 'active' : 'muted' ?>">
              <?= $active ? 'Ativo' : 'Inativo' ?>
            </span>
          </div>
          <h2><?= e($item['name']) ?></h2>
          <p>Atendimento realizado com produtos selecionados e equipe especializada.</p>
          <div class="service-price">
            <strong><?= e(money($item['price'])) ?></strong>
            <span><?= icon('calendar', 14) ?> <?= e($item['duration']) ?> min</span>
          </div>
          <div class="service-metrics">
            <div>
              <span>Custo estimado</span>
              <strong><?= e(money($item['cost'])) ?></strong>
            </div>
            <div>
              <span>Margem</span>
              <strong><?= margin_percent($item['price'], $item['cost']) ?>%</strong>
            </div>
          </div>
          <div class="service-actions">
            <a class="button button--secondary" href="<?= e(page_url('services', ['modal' => 'service', 'id' => $item['id']])) ?>">
              <?= icon('edit', 14) ?> Editar
            </a>
            <form method="post" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle_service">
              <input type="hidden" name="_page" value="services">
              <input type="hidden" name="id" value="<?= e($item['id']) ?>">
              <button class="link-button" type="submit"><?= $active ? 'Desativar' : 'Ativar' ?></button>
            </form>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

function render_service_form(PDO $pdo, ?array $record): string
{
    ob_start();
    ?>
    <label class="field">
      <span>Nome do serviço <b>*</b></span>
      <input name="name" value="<?= e($record['name'] ?? '') ?>" maxlength="120" required>
    </label>
    <div class="form-grid form-grid--three">
      <label class="field">
        <span>Preço <b>*</b></span>
        <input type="number" name="price" min="0.01" max="<?= e(MAX_AMOUNT) ?>" step="0.01" value="<?= e($record['price'] ?? '') ?>" required>
      </label>
      <label class="field">
        <span>Custo <b>*</b></span>
        <input type="number" name="cost" min="0" max="<?= e(MAX_AMOUNT) ?>" step="0.01" value="<?= e($record['cost'] ?? '') ?>" required>
      </label>
      <label class="field">
        <span>Duração (min) <b>*</b></span>
        <input type="number" name="duration" min="1" max="<?= e(MAX_SERVICE_DURATION) ?>" step="1" value="<?= e($record['duration'] ?? '') ?>" required>
      </label>
    </div>
    <?php
    return (string) ob_get_clean();
}
