<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';
require_once __DIR__ . '/actions.php';
require_once __DIR__ . '/views.php';

return [
    'label' => 'Ordens de Serviço',
    'icon' => 'clipboard',
    'render' => 'render_orders',
    'actions' => [
        'save_order' => 'save_order_action',
        'create_order_from_appointment' => 'create_order_from_appointment_action',
        'close_order' => 'close_order_action',
        'cancel_order' => 'cancel_order_action',
    ],
    'forms' => [
        'order' => [
            'title' => 'Nova ordem de serviço',
            'description' => 'Reúna serviços e produtos do cliente em uma única OS.',
            'wide' => true,
            'action' => 'save_order',
            'render' => 'render_order_form',
            'load' => 'find_open_order',
        ],
    ],
];
