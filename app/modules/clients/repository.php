<?php
declare(strict_types=1);

const PET_SEXES = ['Não informado', 'Macho', 'Fêmea'];
const PET_SPECIES = ['Cão', 'Gato', 'Outro'];
/** Quantidade máxima de pets enviados em um único formulário de cliente. */
const MAX_PETS_PER_FORM = 20;

function find_client(PDO $pdo, int $id): ?array
{
    return fetch_one($pdo, 'SELECT * FROM clients WHERE id = ?', [$id]);
}

function search_clients(PDO $pdo, string $term): array
{
    if ($term === '') {
        return fetch_all($pdo, 'SELECT c.* FROM clients c ORDER BY c.name');
    }
    $pattern = like_pattern($term);
    return fetch_all(
        $pdo,
        "SELECT c.* FROM clients c WHERE c.name LIKE ? ESCAPE '!' OR c.phone LIKE ? ESCAPE '!' OR c.cpf LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM pets p WHERE p.client_id = c.id AND p.name LIKE ? ESCAPE '!') ORDER BY c.name",
        [$pattern, $pattern, $pattern, $pattern],
    );
}

function all_clients(PDO $pdo): array
{
    return fetch_all($pdo, 'SELECT id, name FROM clients ORDER BY name');
}

function count_clients(PDO $pdo): int
{
    return (int) fetch_value($pdo, 'SELECT COUNT(*) FROM clients');
}

function count_pets(PDO $pdo): int
{
    return (int) fetch_value($pdo, 'SELECT COUNT(*) FROM pets');
}

function all_pets(PDO $pdo): array
{
    return fetch_all($pdo, 'SELECT id, client_id, name FROM pets ORDER BY name');
}

function client_pets(PDO $pdo, int $clientId): array
{
    return fetch_all($pdo, 'SELECT * FROM pets WHERE client_id = ? ORDER BY name', [$clientId]);
}

/**
 * Nomes dos pets agrupados por cliente, em uma única consulta.
 *
 * @param list<int> $clientIds
 * @return array<int, list<string>>
 */
function pet_names_by_client(PDO $pdo, array $clientIds): array
{
    if (!$clientIds) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($clientIds), '?'));
    $names = [];
    foreach (fetch_all($pdo, "SELECT client_id, name FROM pets WHERE client_id IN ({$placeholders}) ORDER BY id", array_values($clientIds)) as $pet) {
        $names[(int) $pet['client_id']][] = $pet['name'];
    }
    return $names;
}

function pet_belongs_to_client(PDO $pdo, int $petId, int $clientId): bool
{
    return fetch_one($pdo, 'SELECT id FROM pets WHERE id = ? AND client_id = ?', [$petId, $clientId]) !== null;
}

/**
 * Pets com atendimentos ou ordens de serviço não podem ser removidos, para preservar o histórico.
 */
function pet_has_history(PDO $pdo, int $petId): bool
{
    return (int) fetch_value($pdo, 'SELECT (SELECT COUNT(*) FROM appointments WHERE pet_id = ?) + (SELECT COUNT(*) FROM service_orders WHERE pet_id = ?)', [$petId, $petId]) > 0;
}

/**
 * @param array{name: string, species: string, breed: string, sex: string, notes: string} $pet
 */
function insert_pet(PDO $pdo, int $clientId, array $pet): void
{
    execute($pdo, 'INSERT INTO pets (client_id, name, species, breed, sex, notes) VALUES (?, ?, ?, ?, ?, ?)', [$clientId, $pet['name'], $pet['species'], $pet['breed'], $pet['sex'], $pet['notes'] ?: null]);
}

/**
 * @param array{name: string, species: string, breed: string, sex: string, notes: string} $pet
 */
function update_pet(PDO $pdo, int $petId, int $clientId, array $pet): void
{
    execute($pdo, 'UPDATE pets SET name = ?, species = ?, breed = ?, sex = ?, notes = ? WHERE id = ? AND client_id = ?', [$pet['name'], $pet['species'], $pet['breed'], $pet['sex'], $pet['notes'] ?: null, $petId, $clientId]);
}

/**
 * Somente os dígitos de um CPF.
 */
function cpf_digits(string $value): string
{
    return preg_replace('/\D/', '', $value) ?? '';
}

/**
 * Valida o CPF pelos dígitos verificadores.
 */
function valid_cpf(string $value): bool
{
    $digits = cpf_digits($value);
    if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits) === 1) {
        return false;
    }
    for ($position = 9; $position < 11; $position++) {
        $sum = 0;
        for ($index = 0; $index < $position; $index++) {
            $sum += (int) $digits[$index] * ($position + 1 - $index);
        }
        if ((int) $digits[$position] !== (($sum * 10) % 11) % 10) {
            return false;
        }
    }
    return true;
}

/**
 * CPF no formato 000.000.000-00.
 */
function format_cpf(string $value): string
{
    $digits = cpf_digits($value);
    return substr($digits, 0, 3) . '.' . substr($digits, 3, 3) . '.' . substr($digits, 6, 3) . '-' . substr($digits, 9, 2);
}

function cpf_in_use(PDO $pdo, string $cpf, ?int $ignoreClientId = null): bool
{
    $sql = 'SELECT COUNT(*) FROM clients WHERE cpf = ?';
    $params = [$cpf];
    if ($ignoreClientId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $ignoreClientId;
    }
    return (int) fetch_value($pdo, $sql, $params) > 0;
}
