<?php
declare(strict_types=1);

const USER_ROLES = ['Administradora', 'Atendente'];

function all_users(PDO $pdo): array
{
    return fetch_all($pdo, 'SELECT id, name, email, role, created_at FROM users ORDER BY name');
}

function all_staff_members(PDO $pdo): array
{
    return fetch_all($pdo, 'SELECT id, name FROM users ORDER BY name, id');
}

function find_staff_member(PDO $pdo, int $id): ?array
{
    return fetch_one($pdo, 'SELECT id, name FROM users WHERE id = ?', [$id]);
}

function staff_member_id_by_name(PDO $pdo, string $name): ?int
{
    $id = fetch_value($pdo, 'SELECT id FROM users WHERE name = ? ORDER BY id LIMIT 1', [$name]);
    return $id === false || $id === null ? null : (int) $id;
}

function staff_member_options(PDO $pdo, string $selectedName = ''): string
{
    $selectedId = $selectedName === '' ? null : staff_member_id_by_name($pdo, $selectedName);
    return select_options(
        array_column(all_staff_members($pdo), 'name', 'id'),
        $selectedId === null ? null : (string) $selectedId,
    );
}

function user_email_in_use(PDO $pdo, string $email): bool
{
    return (int) fetch_value($pdo, 'SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(?)', [$email]) > 0;
}
