<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';
require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/views.php';

return [
    'label' => 'Usuários',
    'icon' => 'users',
    'render' => 'render_users',
    'actions' => [
        'save_user' => 'save_user_action',
    ],
    'forms' => [
        'user' => [
            'title' => 'Novo usuário',
            'description' => 'Crie um acesso para a equipe entrar no sistema.',
            'action' => 'save_user',
            'render' => 'render_user_form',
        ],
    ],
];
