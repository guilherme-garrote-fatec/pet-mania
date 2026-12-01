<?php
declare(strict_types=1);

function save_user_action(PDO $pdo): never
{
    $name = required_value('name', 'o nome do usuário', 'users');
    $email = strtolower(required_value('email', 'o e-mail', 'users'));
    $role = required_value('role', 'o perfil do usuário', 'users');
    $password = post_value('password');
    $passwordConfirmation = post_value('password_confirmation');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        action_error('Informe um e-mail válido.', 'users');
    }
    if (!within_lengths([$name, 120], [$email, 160])) {
        action_error('O nome ou e-mail ultrapassou o tamanho permitido.', 'users');
    }
    if (!in_array($role, USER_ROLES, true)) {
        action_error('Selecione um perfil válido.', 'users');
    }
    if (text_length($password) < 12) {
        action_error('A senha deve ter pelo menos 12 caracteres.', 'users');
    }
    if (strlen($password) > 72) {
        action_error('A senha deve ter no máximo 72 bytes.', 'users');
    }
    if ($password !== $passwordConfirmation) {
        action_error('A confirmação da senha não confere.', 'users');
    }
    if (user_email_in_use($pdo, $email)) {
        action_error('Este e-mail já está cadastrado.', 'users');
    }

    execute(
        $pdo,
        'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)',
        [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role],
    );

    set_flash('Usuário cadastrado com sucesso.');
    redirect_to('users');
}
