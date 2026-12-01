-- Vincula uma ordem de serviço ao agendamento que originou o atendimento.
-- Execute uma única vez após 2026-11-30-ordens-de-servico.sql.

ALTER TABLE service_orders ADD COLUMN appointment_id BIGINT UNSIGNED NULL AFTER id;
ALTER TABLE service_orders ADD UNIQUE KEY uq_service_orders_appointment (appointment_id);
ALTER TABLE service_orders
    ADD CONSTRAINT fk_orders_appointment
    FOREIGN KEY (appointment_id) REFERENCES appointments (id) ON DELETE SET NULL;
