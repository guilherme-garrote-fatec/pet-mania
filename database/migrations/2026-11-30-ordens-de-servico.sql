-- Atualiza bancos criados antes da versão com Ordem de Serviço, CPF e múltiplos pets.
-- Execute uma única vez: mysql -u petmania -p pet_mania < database/migrations/2026-11-30-ordens-de-servico.sql

ALTER TABLE clients ADD COLUMN cpf VARCHAR(14) NULL AFTER name;
ALTER TABLE clients ADD UNIQUE KEY uq_clients_cpf (cpf);

ALTER TABLE pets ADD COLUMN species VARCHAR(30) NOT NULL DEFAULT 'Cão' AFTER name;
ALTER TABLE pets ADD COLUMN notes VARCHAR(255) NULL AFTER sex;

ALTER TABLE appointments ADD INDEX idx_appointments_professional (professional, appointment_date, appointment_time);

CREATE TABLE IF NOT EXISTS service_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    pet_id BIGINT UNSIGNED NULL,
    professional VARCHAR(120) NULL,
    opened_at DATE NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'Aberta',
    notes VARCHAR(255) NULL,
    total DECIMAL(10,2) NOT NULL DEFAULT 0,
    closed_at DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_client FOREIGN KEY (client_id) REFERENCES clients (id) ON DELETE RESTRICT,
    CONSTRAINT fk_orders_pet FOREIGN KEY (pet_id) REFERENCES pets (id) ON DELETE RESTRICT,
    INDEX idx_orders_status_date (status, opened_at),
    INDEX idx_orders_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    item_type VARCHAR(20) NOT NULL,
    service_id BIGINT UNSIGNED NULL,
    product_id BIGINT UNSIGNED NULL,
    description VARCHAR(160) NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES service_orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_order_items_service FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE RESTRICT,
    INDEX idx_order_items_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
