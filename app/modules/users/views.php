<?php
declare(strict_types=1);

function render_users(PDO $pdo, array $user): string
{
    $users = all_users($pdo);
    ob_start();
    ?>
    <div class="page-header">
      <div>
        <span>ACESSO AO SISTEMA</span>
        <h1>Usuários</h1>
        <p>Gerencie quem pode entrar na Pet Mania.</p>
      </div>
      <a class="button button--primary" href="<?= e(page_url('users', ['modal' => 'user'])) ?>">
        <?= icon('plus', 17) ?>Novo usuário
      </a>
    </div>

    <article class="panel">
      <div class="panel-head padded">
        <div><span>CONTAS CADASTRADAS</span><h2><?= count($users) ?> usuário(s)</h2></div>
      </div>
      <div class="simple-list user-list">
        <?php foreach ($users as $account): ?>
          <div>
            <span class="avatar"><?= e(text_prefix($account['name'], 1)) ?></span>
            <p>
              <strong><?= e($account['name']) ?></strong>
              <small><?= e($account['email']) ?></small>
            </p>
            <span class="status-badge status-badge--active"><?= e($account['role']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </article>
    <?php
    return (string) ob_get_clean();
}

function render_user_form(PDO $pdo, ?array $record): string
{
    ob_start();
    ?>
    <label class="field">
      <span>Nome completo <b>*</b></span>
      <input name="name" maxlength="120" autocomplete="name" required>
    </label>
    <label class="field">
      <span>E-mail <b>*</b></span>
      <input type="email" name="email" maxlength="160" autocomplete="email" required>
    </label>
    <label class="field">
      <span>Perfil <b>*</b></span>
      <select name="role" required>
        <option value="" disabled selected>Selecione o perfil</option>
        <?= select_options(['Administradora' => 'Administradora', 'Atendente' => 'Atendente'], null) ?>
      </select>
    </label>
    <label class="field">
      <span>Senha <b>*</b></span>
      <input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required>
      <small>Use pelo menos 12 caracteres (máximo de 72 bytes).</small>
    </label>
    <label class="field">
      <span>Confirme a senha <b>*</b></span>
      <input type="password" name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password" required>
    </label>
    <?php
    return (string) ob_get_clean();
}
