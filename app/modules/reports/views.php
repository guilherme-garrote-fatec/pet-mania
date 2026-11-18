<?php
declare(strict_types=1);

function render_reports(PDO $pdo, array $user): string
{
    [$period, $start, $end] = report_period();
    $type = report_type();
    $totals = transaction_totals($pdo, $start, $end);
    $appointmentStats = period_appointment_stats($pdo, $start, $end);
    $services = service_performance($pdo, $start, $end);
    $maxCount = max(array_map(static fn(array $service): int => (int) $service['count'], $services) ?: [1]);
    $rows = transactions_between($pdo, $start, $end, $type === 'all' ? null : $type, 50);
    $rate = $appointmentStats['total'] > 0 ? round($appointmentStats['completed'] / $appointmentStats['total'] * 100) : 0;
    $exportUrl = page_url('reports', ['period' => $period, 'type' => $type, 'export' => 'csv']);
    ob_start();
    ?>
    <div class="page-header">
      <div>
        <span>ANÁLISE DO NEGÓCIO</span>
        <h1>Relatórios</h1>
        <p>Dados consolidados para decisões mais inteligentes.</p>
      </div>
      <a class="button button--primary" href="<?= e($exportUrl) ?>">
        <?= icon('chart', 17) ?> Exportar CSV
      </a>
    </div>
    <form method="get" class="report-filters">
      <input type="hidden" name="page" value="reports">
      <label>
        <span>Período</span>
        <select name="period">
          <?php foreach (REPORT_PERIODS as $value => $label): ?>
            <option value="<?= e($value) ?>"<?= $period === $value ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        <span>Tipo de relatório</span>
        <select name="type">
          <?php foreach (REPORT_TYPES as $value => $label): ?>
            <option value="<?= e($value) ?>"<?= $type === $value ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="button button--secondary" type="submit">Aplicar filtros</button>
    </form>
    <section class="report-grid">
      <article class="panel">
        <div class="panel-head">
          <div>
            <span>DESEMPENHO</span>
            <h2>Serviços pagos no período</h2>
          </div>
        </div>
        <div class="ranking">
          <?php if (!$services): ?>
            <p class="muted">Nenhum serviço pago neste período.</p>
          <?php endif; ?>
          <?php foreach ($services as $index => $service): ?>
            <div>
              <b><?= $index + 1 ?></b>
              <span>
                <strong><?= e($service['name']) ?></strong>
                <small><?= e($service['count']) ?> atendimento(s) pago(s)</small>
              </span>
              <i>
                <em style="width:<?= $maxCount > 0 ? max(3, (int) ((int) $service['count'] / $maxCount * 100)) : 3 ?>%"></em>
              </i>
              <strong><?= e(money((float) $service['price'] * (int) $service['count'])) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      </article>
      <article class="panel report-summary">
        <div class="panel-head">
          <div>
            <span>RESUMO</span>
            <h2>Indicadores do período</h2>
          </div>
          <span class="period-pill"><?= e(REPORT_PERIODS[$period]) ?></span>
        </div>
        <div class="summary-number">
          <span>Taxa de conclusão</span>
          <strong><?= $rate ?>%</strong>
          <small><?= e($appointmentStats['completed']) ?> de <?= e($appointmentStats['total']) ?> atendimentos</small>
        </div>
        <div class="summary-grid">
          <div><span>Receita</span><strong><?= e(money($totals['Receita'])) ?></strong></div>
          <div><span>Custos</span><strong><?= e(money($totals['Custo'])) ?></strong></div>
          <div><span>Comissões</span><strong><?= e(money($totals['Comissão'])) ?></strong></div>
          <div><span>Cancelamentos</span><strong><?= e($appointmentStats['cancelled']) ?></strong></div>
        </div>
      </article>
    </section>
    <article class="panel table-panel">
      <div class="panel-head padded">
        <div>
          <span>ANÁLISE</span>
          <h2>Resultado por serviço</h2>
        </div>
      </div>
      <div class="data-table">
        <div class="table-row report-row table-head">
          <span>Serviço</span>
          <span>Atendimentos pagos</span>
          <span>Receita</span>
          <span>Custos</span>
          <span>Margem</span>
        </div>
        <?php foreach ($services as $service): ?>
          <div class="table-row report-row">
            <span><strong><?= e($service['name']) ?></strong></span>
            <span><?= e($service['count']) ?></span>
            <span><?= e(money((float) $service['price'] * (int) $service['count'])) ?></span>
            <span><?= e(money((float) $service['cost'] * (int) $service['count'])) ?></span>
            <span class="positive"><strong><?= margin_percent($service['price'], $service['cost']) ?>%</strong></span>
          </div>
        <?php endforeach; ?>
        <?php if (!$services): ?>
          <div class="table-empty" style="grid-column:span 5">
            <?= icon('paw', 25) ?>
            <strong>Nenhum registro encontrado</strong>
            <span>Os serviços pagos no período aparecerão aqui.</span>
          </div>
        <?php endif; ?>
      </div>
    </article>
    <article class="panel table-panel report-transactions">
      <div class="panel-head padded">
        <div>
          <span>MOVIMENTAÇÕES</span>
          <h2>Lançamentos do período</h2>
        </div>
      </div>
      <div class="data-table">
        <div class="table-row finance-row table-head">
          <span>Data</span>
          <span>Descrição</span>
          <span>Tipo</span>
          <span>Valor</span>
        </div>
        <?php foreach ($rows as $item): ?>
          <div class="table-row finance-row">
            <span><?= e(date_br($item['transaction_date'])) ?></span>
            <span><strong><?= e($item['description']) ?></strong></span>
            <span><?= e($item['type']) ?></span>
            <span class="<?= $item['type'] === 'Receita' ? 'positive' : 'negative' ?>">
              <strong><?= e(money($item['value'])) ?></strong>
            </span>
          </div>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <div class="table-empty" style="grid-column:span 4">
            <?= icon('paw', 25) ?>
            <strong>Nenhum registro encontrado</strong>
            <span>Não há lançamentos para esse período e filtro.</span>
          </div>
        <?php endif; ?>
      </div>
    </article>
    <?php
    return (string) ob_get_clean();
}
