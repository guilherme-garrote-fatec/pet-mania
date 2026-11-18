<?php
declare(strict_types=1);

function transaction_type_class(string $type): string
{
    return match ($type) {
        'Comissão' => 'comissao',
        'Custo' => 'custo',
        default => 'receita',
    };
}

function render_finance(PDO $pdo, array $user): string
{
    $totals = current_month_totals($pdo);
    $profit = net_profit($totals);
    $rows = recent_transactions($pdo, 100);
    ob_start();
    ?>
    <div class="page-header">
      <div>
        <span>CONTROLE DO NEGÓCIO</span>
        <h1>Financeiro</h1>
        <p>Visão clara das receitas, despesas e resultados.</p>
      </div>
      <a class="button button--primary" href="<?= e(page_url('finance', ['modal' => 'transaction'])) ?>">
        <?= icon('plus', 17) ?>Novo lançamento
      </a>
    </div>
    <section class="stats-grid">
      <article class="stat-card">
        <span class="stat-icon stat-icon--green"><?= icon('trend', 20) ?></span>
        <div class="stat-copy">
          <span>Receitas no mês</span>
          <strong><?= e(money($totals['Receita'])) ?></strong>
          <small>Lançamentos confirmados</small>
        </div>
      </article>
      <article class="stat-card">
        <span class="stat-icon stat-icon--coral"><?= icon('wallet', 20) ?></span>
        <div class="stat-copy">
          <span>Custos no mês</span>
          <strong><?= e(money($totals['Custo'])) ?></strong>
          <small>Custos registrados</small>
        </div>
      </article>
      <article class="stat-card">
        <span class="stat-icon stat-icon--gold"><?= icon('users', 20) ?></span>
        <div class="stat-copy">
          <span>Comissões no mês</span>
          <strong><?= e(money($totals['Comissão'])) ?></strong>
          <small>Equipe de serviços</small>
        </div>
      </article>
      <article class="stat-card">
        <span class="stat-icon stat-icon--blue"><?= icon('chart', 20) ?></span>
        <div class="stat-copy">
          <span>Lucro líquido</span>
          <strong><?= e(money($profit)) ?></strong>
          <small><?= e($totals['Receita'] > 0 ? round($profit / $totals['Receita'] * 100) . '% de margem' : 'Sem receita neste mês') ?></small>
        </div>
      </article>
    </section>
    <article class="panel table-panel">
      <div class="panel-head padded">
        <div>
          <span>MOVIMENTAÇÕES</span>
          <h2>Lançamentos recentes</h2>
        </div>
        <span class="period-pill">Até 100 registros</span>
      </div>
      <div class="data-table">
        <div class="table-row finance-row table-head">
          <span>Data</span>
          <span>Descrição</span>
          <span>Tipo</span>
          <span>Valor</span>
          <span></span>
        </div>
        <?php if (!$rows): ?>
          <div class="table-empty" style="grid-column:span 4">
            <?= icon('paw', 25) ?>
            <strong>Nenhum registro encontrado</strong>
            <span>Registre uma movimentação para acompanhar as finanças.</span>
          </div>
        <?php endif; ?>
        <?php foreach ($rows as $item): ?>
          <?php $income = $item['type'] === 'Receita'; ?>
          <div class="table-row finance-row">
            <span><?= e(date_br($item['transaction_date'])) ?></span>
            <span><strong><?= e($item['description']) ?></strong></span>
            <span>
              <span class="transaction-type transaction-type--<?= e(transaction_type_class($item['type'])) ?>">
                <?= e($item['type']) ?>
              </span>
            </span>
            <span class="<?= $income ? 'positive' : 'negative' ?>">
              <strong><?= $income ? '+' : '−' ?> <?= e(money($item['value'])) ?></strong>
            </span>
            <span class="row-actions">
              <?php if ((int) $item['is_manual'] === 1): ?>
                <a class="icon-button" title="Editar lançamento" href="<?= e(page_url('finance', ['modal' => 'transaction', 'id' => $item['id']])) ?>">
                  <?= icon('edit', 15) ?>
                </a>
                <form method="post" class="inline-form" data-confirm="Remover este lançamento manual?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_transaction">
                  <input type="hidden" name="_page" value="finance">
                  <input type="hidden" name="id" value="<?= e($item['id']) ?>">
                  <button class="icon-button icon-button--danger" type="submit"><?= icon('close', 15) ?></button>
                </form>
              <?php else: ?>
                <span class="muted">Automático</span>
              <?php endif; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </article>
    <?php
    return (string) ob_get_clean();
}

function render_transaction_form(PDO $pdo, ?array $record): string
{
    ob_start();
    ?>
    <div class="form-grid">
      <label class="field">
        <span>Tipo <b>*</b></span>
        <select name="type" required>
          <option value="">Selecione</option>
          <?php foreach (TRANSACTION_TYPES as $type): ?>
            <option value="<?= e($type) ?>"<?= ($record['type'] ?? '') === $type ? ' selected' : '' ?>>
              <?= e($type) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">
        <span>Data <b>*</b></span>
        <input type="date" name="date" value="<?= e($record['transaction_date'] ?? date('Y-m-d')) ?>" required>
      </label>
    </div>
    <label class="field">
      <span>Descrição <b>*</b></span>
      <input name="description" value="<?= e($record['description'] ?? '') ?>" maxlength="180" required placeholder="Ex.: Compra de insumos">
    </label>
    <label class="field">
      <span>Valor <b>*</b></span>
      <input type="number" name="value" min="0.01" max="<?= e(MAX_AMOUNT) ?>" step="0.01" value="<?= e($record['value'] ?? '') ?>" required>
    </label>
    <?php
    return (string) ob_get_clean();
}
