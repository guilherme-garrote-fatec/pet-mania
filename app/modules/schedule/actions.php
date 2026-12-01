<?php
declare(strict_types=1);

function save_appointment_action(PDO $pdo): never
{
    $id = optional_id('id');
    $clientId = valid_id('client_id', 'o cliente', 'schedule');
    $petId = valid_id('pet_id', 'o pet', 'schedule');
    $serviceId = valid_id('service_id', 'o serviço', 'schedule');
    $date = required_value('date', 'a data', 'schedule');
    $time = required_value('time', 'o horário', 'schedule');
    $professionalId = valid_id('professional_id', 'o funcionário', 'schedule');
    $staffMember = find_staff_member($pdo, $professionalId);
    if ($staffMember === null) {
        action_error('Selecione um funcionário cadastrado.', 'schedule');
    }
    $professional = (string) $staffMember['name'];
    if (!within_lengths([$professional, 120]) || !valid_date($date) || !valid_time($time)) {
        action_error('Informe profissional, data e horário válidos.', 'schedule');
    }
    if ($id && find_editable_appointment($pdo, $id) === null) {
        if (order_for_appointment($pdo, $id) !== null) {
            action_error('Agendamentos vinculados a uma OS não podem ser editados.', 'schedule');
        }
        action_error('Somente agendamentos pendentes podem ser editados.', 'schedule');
    }
    if (!pet_belongs_to_client($pdo, $petId, $clientId)) {
        action_error('O pet selecionado não pertence a este cliente.', 'schedule');
    }
    if (!is_active_service($pdo, $serviceId)) {
        action_error('Selecione um serviço ativo.', 'schedule');
    }
    if (is_time_slot_taken($pdo, $date, $time, $professional, $id)) {
        action_error('Horário indisponível para este profissional.', 'schedule', ['date' => $date]);
    }

    if ($id) {
        $updated = execute($pdo, "UPDATE appointments SET client_id = ?, pet_id = ?, service_id = ?, professional = ?, appointment_date = ?, appointment_time = ? WHERE id = ? AND status = 'Agendado' AND NOT EXISTS (SELECT 1 FROM service_orders so WHERE so.appointment_id = appointments.id)", [$clientId, $petId, $serviceId, $professional, $date, $time, $id]);
        if ($updated !== 1) {
            action_error('Agendamentos vinculados a uma OS não podem ser editados.', 'schedule');
        }
        set_flash('Agendamento atualizado.');
    } else {
        execute($pdo, "INSERT INTO appointments (client_id, pet_id, service_id, professional, appointment_date, appointment_time, status) VALUES (?, ?, ?, ?, ?, ?, 'Agendado')", [$clientId, $petId, $serviceId, $professional, $date, $time]);
        set_flash('Agendamento criado com sucesso.');
    }
    redirect_to('schedule', ['date' => $date]);
}

function complete_appointment_action(PDO $pdo): never
{
    $id = valid_id('id', 'o agendamento', 'schedule');
    $pdo->beginTransaction();
    $appointment = fetch_one($pdo, 'SELECT id, appointment_date, status FROM appointments WHERE id = ?' . lock_clause($pdo), [$id]);
    if ($appointment === null || in_array($appointment['status'], ['Cancelado', 'Concluído'], true)) {
        $pdo->rollBack();
        action_error('Este agendamento não pode ser concluído.', 'schedule');
    }
    if (order_for_appointment($pdo, $id) !== null) {
        $pdo->rollBack();
        action_error('Este atendimento está vinculado a uma OS. Conclua-o pela área de Ordens de Serviço.', 'schedule');
    }
    $updated = execute($pdo, "UPDATE appointments SET status = 'Concluído' WHERE id = ? AND status <> 'Concluído' AND status <> 'Cancelado'", [$id]);
    if ($updated !== 1) {
        $pdo->rollBack();
        action_error('O agendamento já foi atualizado.', 'schedule');
    }

    $pdo->commit();

    set_flash('Atendimento concluído. Registre o pagamento quando receber.');
    redirect_to('schedule', ['date' => $appointment['appointment_date']]);
}

function pay_appointment_action(PDO $pdo): never
{
    $id = valid_id('id', 'o agendamento', 'schedule');
    $pdo->beginTransaction();
    $appointment = fetch_one(
        $pdo,
        'SELECT a.id, a.appointment_date, a.status, a.paid_at, a.professional, p.name AS pet_name, s.name AS service_name, s.price, s.cost FROM appointments a JOIN pets p ON p.id = a.pet_id JOIN services s ON s.id = a.service_id WHERE a.id = ?' . lock_clause($pdo),
        [$id],
    );
    if ($appointment === null || $appointment['status'] !== 'Concluído' || $appointment['paid_at'] !== null) {
        $pdo->rollBack();
        action_error('Somente atendimentos concluídos e ainda não pagos podem receber pagamento.', 'schedule');
    }
    if (order_for_appointment($pdo, $id) !== null) {
        $pdo->rollBack();
        action_error('O recebimento deste atendimento deve ser feito pela OS vinculada.', 'schedule');
    }

    $paymentDate = date('Y-m-d');
    $updated = execute($pdo, "UPDATE appointments SET paid_at = ? WHERE id = ? AND status = 'Concluído' AND paid_at IS NULL", [$paymentDate, $id]);
    if ($updated !== 1) {
        $pdo->rollBack();
        action_error('O agendamento já foi atualizado.', 'schedule');
    }

    record_automatic_transaction($pdo, $paymentDate, 'Serviço · ' . $appointment['service_name'] . ' · ' . $appointment['pet_name'], 'Receita', (float) $appointment['price']);
    record_automatic_transaction($pdo, $paymentDate, 'Insumos · ' . $appointment['pet_name'], 'Custo', (float) $appointment['cost']);
    record_automatic_transaction($pdo, $paymentDate, 'Comissão · ' . $appointment['professional'], 'Comissão', (float) $appointment['price'] * COMMISSION_RATE);
    $pdo->commit();

    set_flash('Pagamento registrado e financeiro atualizado.');
    redirect_to('schedule', ['date' => $appointment['appointment_date']]);
}

function cancel_appointment_action(PDO $pdo): never
{
    $id = valid_id('id', 'o agendamento', 'schedule');
    $date = fetch_value($pdo, 'SELECT appointment_date FROM appointments WHERE id = ?', [$id]);
    $cancelled = execute($pdo, "UPDATE appointments SET status = 'Cancelado' WHERE id = ? AND status = 'Agendado' AND NOT EXISTS (SELECT 1 FROM service_orders so WHERE so.appointment_id = appointments.id)", [$id]);
    if ($cancelled) {
        set_flash('Agendamento cancelado.');
    } else {
        $linkedOrder = order_for_appointment($pdo, $id);
        if ($linkedOrder !== null) {
            $message = $linkedOrder['status'] === 'Aberta'
                ? 'Cancele a OS vinculada para cancelar este agendamento.'
                : 'Este agendamento já foi encerrado pela OS vinculada.';
            set_flash($message, 'error');
        } else {
            set_flash('Somente agendamentos pendentes podem ser cancelados.', 'error');
        }
    }
    redirect_to('schedule', is_string($date) ? ['date' => $date] : []);
}
