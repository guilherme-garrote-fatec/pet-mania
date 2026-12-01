<?php
declare(strict_types=1);

function render_clients(PDO $pdo, array $user): string
{
    $query = query_value('q');
    $clients = search_clients($pdo, $query);
    $selectedId = query_id('selected') ?? (int) ($clients[0]['id'] ?? 0);
    $active = null;
    foreach ($clients as $client) {
        if ((int) $client['id'] === $selectedId) {
            $active = $client;
            break;
        }
    }

    $petNames = pet_names_by_client($pdo, array_map(
        static fn(array $client): int => (int) $client['id'],
        $clients,
    ));
    $totalPets = count_pets($pdo);

    ob_start();
    ?>
    <div class="page-header">
      <div>
        <span>RELACIONAMENTO</span>
        <h1>Clientes &amp; Pets</h1>
        <p><?= count($clients) ?> tutores na busca · <?= $totalPets ?> pets cadastrados.</p>
      </div>
      <a class="button button--primary" href="<?= e(page_url('clients', ['modal' => 'client'])) ?>">
        <?= icon('plus', 17) ?>Novo cliente
      </a>
    </div>

    <section class="clients-layout">
      <article class="panel client-list-panel">
        <form method="get" class="search-box">
          <?= icon('search', 17) ?>
          <input type="hidden" name="page" value="clients">
          <input type="search" name="q" value="<?= e($query) ?>" placeholder="Buscar cliente ou pet...">
        </form>

        <div class="client-list">
          <?php foreach ($clients as $client): ?>
            <?php $isActive = $active && (int) $active['id'] === (int) $client['id']; ?>
            <a
              class="<?= $isActive ? 'active' : '' ?>"
              href="<?= e(page_url('clients', ['q' => $query, 'selected' => $client['id']])) ?>"
            >
              <span class="avatar"><?= e(text_prefix($client['name'], 1)) ?></span>
              <p>
                <strong><?= e($client['name']) ?></strong>
                <small><?= e(implode(', ', $petNames[(int) $client['id']] ?? []) ?: 'Sem pets cadastrados') ?></small>
              </p>
              <?= icon('arrow', 15) ?>
            </a>
          <?php endforeach; ?>

          <?php if (!$clients): ?>
            <div class="table-empty" style="grid-column:span 1">
              <?= icon('paw', 25) ?>
              <strong>Nenhum registro encontrado</strong>
              <span>Cadastre um tutor para começar.</span>
            </div>
          <?php endif; ?>
        </div>
      </article>

      <?php if ($active): ?>
        <?= render_client_detail($pdo, $active) ?>
      <?php else: ?>
        <article class="panel empty-panel">
          <div class="table-empty" style="grid-column:span 1">
            <?= icon('paw', 25) ?>
            <strong>Nenhum registro encontrado</strong>
            <span>Selecione um cliente para ver os detalhes.</span>
          </div>
        </article>
      <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}

function render_client_detail(PDO $pdo, array $client): string
{
    $pets = client_pets($pdo, (int) $client['id']);
    $appointments = client_appointment_history($pdo, (int) $client['id'], 8);
    $orders = client_orders($pdo, (int) $client['id'], 5);
    $editUrl = page_url('clients', ['modal' => 'client', 'id' => $client['id']]);

    ob_start();
    ?>
    <article class="panel client-detail">
      <div class="client-hero">
        <span class="avatar avatar--large"><?= e(text_prefix($client['name'], 1)) ?></span>
        <div>
          <span>CLIENTE CADASTRADO</span>
          <h2><?= e($client['name']) ?></h2>
          <p>CPF <?= e($client['cpf'] ?: 'não informado') ?> · <?= e($client['phone']) ?> · <?= e($client['email'] ?: 'E-mail não informado') ?></p>
        </div>
        <a class="icon-button" title="Editar cliente" href="<?= e($editUrl) ?>">
          <?= icon('edit', 17) ?>
        </a>
      </div>

      <div class="section-title">
        <div>
          <span>PETS</span>
          <strong><?= count($pets) ?> companheiro(s) cadastrado(s)</strong>
        </div>
        <a href="<?= e($editUrl) ?>">+ Adicionar ou editar pets</a>
      </div>

      <div class="pet-cards">
        <?php foreach ($pets as $pet): ?>
          <div>
            <span class="pet-avatar pet-avatar--large"><?= icon('paw', 19) ?></span>
            <p>
              <strong><?= e($pet['name']) ?></strong>
              <small><?= e($pet['species']) ?> · <?= e($pet['breed']) ?> · <?= e($pet['sex']) ?></small>
              <?php if (!empty($pet['notes'])): ?><small class="pet-notes"><?= e($pet['notes']) ?></small><?php endif; ?>
            </p>
          </div>
        <?php endforeach; ?>

        <?php if (!$pets): ?>
          <p class="muted">Nenhum pet cadastrado.</p>
        <?php endif; ?>
      </div>

      <div class="section-title">
        <div>
          <span>HISTÓRICO</span>
          <strong>Últimos atendimentos</strong>
        </div>
      </div>

      <div class="simple-list">
        <?php foreach ($appointments as $item): ?>
          <div>
            <span><?= icon('scissors', 16) ?></span>
            <p>
              <strong><?= e($item['service_name']) ?> · <?= e($item['pet_name']) ?></strong>
              <small><?= e(date_br($item['appointment_date'])) ?> · <?= e(short_time($item['appointment_time'])) ?></small>
            </p>
            <span class="status-badge status-badge--<?= e(status_class($item['status'])) ?>"><?= e($item['status']) ?></span>
          </div>
        <?php endforeach; ?>

        <?php if (!$appointments): ?>
          <p class="muted">Nenhum atendimento registrado.</p>
        <?php endif; ?>
      </div>

      <div class="section-title">
        <div>
          <span>ORDENS DE SERVIÇO</span>
          <strong>Serviços e compras do cliente</strong>
        </div>
        <a href="<?= e(page_url('orders', ['modal' => 'order', 'client' => $client['id']])) ?>">+ Nova OS</a>
      </div>

      <div class="simple-list">
        <?php foreach ($orders as $order): ?>
          <div>
            <span><?= icon('clipboard', 16) ?></span>
            <p>
              <strong><?= e(order_number($order['id'])) ?><?= $order['pet_name'] ? ' · ' . e($order['pet_name']) : '' ?> · <?= e(money($order['total'])) ?></strong>
              <small>Aberta em <?= e(date_br($order['opened_at'])) ?></small>
            </p>
            <span class="status-badge status-badge--<?= e(order_status_class($order['status'])) ?>"><?= e($order['status']) ?></span>
          </div>
        <?php endforeach; ?>

        <?php if (!$orders): ?>
          <p class="muted">Nenhuma ordem de serviço registrada.</p>
        <?php endif; ?>
      </div>
    </article>
    <?php
    return (string) ob_get_clean();
}

function render_client_form(PDO $pdo, ?array $record): string
{
    $editing = $record !== null;
    $pets = $editing ? client_pets($pdo, (int) $record['id']) : [];

    ob_start();
    ?>
    <div class="form-section-title">Dados do tutor</div>

    <label class="field">
      <span>Nome completo <b>*</b></span>
      <input
        name="name"
        value="<?= e($record['name'] ?? '') ?>"
        maxlength="120"
        required
        placeholder="Ex.: Fernanda Souza"
      >
    </label>

    <div class="form-grid form-grid--three">
      <label class="field">
        <span>CPF <b>*</b></span>
        <input
          name="cpf"
          value="<?= e($record['cpf'] ?? '') ?>"
          maxlength="14"
          required
          inputmode="numeric"
          placeholder="000.000.000-00"
          data-mask="cpf"
        >
      </label>
      <label class="field">
        <span>Telefone <b>*</b></span>
        <input
          name="phone"
          value="<?= e($record['phone'] ?? '') ?>"
          maxlength="40"
          required
          inputmode="tel"
          placeholder="(00) 00000-0000"
          data-mask="phone"
        >
      </label>
      <label class="field">
        <span>E-mail</span>
        <input
          type="email"
          name="email"
          value="<?= e($record['email'] ?? '') ?>"
          maxlength="160"
          placeholder="email@exemplo.com"
        >
      </label>
    </div>

    <div class="form-section-title form-section-title--split">
      <span>Pets do tutor</span>
      <button class="button button--secondary button--small" type="button" data-add-row="pet">
        <?= icon('plus', 14) ?>Adicionar outro pet
      </button>
    </div>
    <p class="muted">Cadastre quantos pets forem necessários. Linhas novas deixadas em branco são ignoradas.</p>

    <div class="repeat-list" data-rows="pet">
      <?php foreach ($pets as $index => $pet): ?>
        <?= render_pet_fields((string) $index, $pet) ?>
      <?php endforeach; ?>
      <?php if (!$pets): ?>
        <?= render_pet_fields('0', null, true) ?>
      <?php endif; ?>
    </div>
    <template data-row-template="pet"><?= render_pet_fields('__INDEX__', null) ?></template>
    <?php
    return (string) ob_get_clean();
}

/**
 * Campos de um pet no formulário do cliente. $index é a chave usada em pets[$index][...].
 */
function render_pet_fields(string $index, ?array $pet, bool $required = false): string
{
    $field = static fn(string $name): string => 'pets[' . $index . '][' . $name . ']';
    ob_start();
    ?>
    <fieldset class="repeat-row" data-row>
      <legend><?= icon('paw', 14) ?> <?= $pet ? e($pet['name']) : 'Novo pet' ?></legend>
      <?php if ($pet): ?>
        <input type="hidden" name="<?= e($field('id')) ?>" value="<?= e($pet['id']) ?>">
      <?php endif; ?>
      <div class="form-grid form-grid--three">
        <label class="field">
          <span>Nome do pet <?= $required || $pet ? '<b>*</b>' : '' ?></span>
          <input name="<?= e($field('name')) ?>" value="<?= e($pet['name'] ?? '') ?>" maxlength="100"<?= $required || $pet ? ' required' : '' ?>>
        </label>
        <label class="field">
          <span>Espécie</span>
          <select name="<?= e($field('species')) ?>">
            <?= select_options(array_combine(PET_SPECIES, PET_SPECIES), $pet['species'] ?? 'Cão') ?>
          </select>
        </label>
        <label class="field">
          <span>Raça <?= $required || $pet ? '<b>*</b>' : '' ?></span>
          <input name="<?= e($field('breed')) ?>" value="<?= e($pet['breed'] ?? '') ?>" maxlength="100" placeholder="Ex.: SRD"<?= $required || $pet ? ' required' : '' ?>>
        </label>
      </div>
      <div class="form-grid">
        <label class="field">
          <span>Sexo</span>
          <select name="<?= e($field('sex')) ?>">
            <?= select_options(array_combine(PET_SEXES, PET_SEXES), $pet['sex'] ?? 'Não informado') ?>
          </select>
        </label>
        <label class="field">
          <span>Observações</span>
          <input name="<?= e($field('notes')) ?>" value="<?= e($pet['notes'] ?? '') ?>" maxlength="255" placeholder="Ex.: alérgico, bravo...">
        </label>
      </div>
      <?php if ($pet): ?>
        <label class="check-field">
          <input type="checkbox" name="<?= e($field('remove')) ?>" value="1">
          Remover este pet (somente sem atendimentos registrados)
        </label>
      <?php elseif (!$required): ?>
        <button class="link-button" type="button" data-remove-row>Remover linha</button>
      <?php endif; ?>
    </fieldset>
    <?php
    return (string) ob_get_clean();
}
