<?php
declare(strict_types=1);

/**
 * Grava o tutor e todos os pets enviados no formulário (vários por cadastro).
 */
function save_client_action(PDO $pdo): never
{
    $id = optional_id('id');
    $name = required_value('name', 'o nome do tutor', 'clients');
    $cpfInput = required_value('cpf', 'o CPF', 'clients');
    $phone = required_value('phone', 'o telefone', 'clients');
    $email = post_value('email');
    if (!valid_cpf($cpfInput)) {
        action_error('Informe um CPF válido.', 'clients');
    }
    $cpf = format_cpf($cpfInput);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        action_error('Informe um e-mail válido.', 'clients');
    }
    if (!within_lengths([$name, 120], [$phone, 40], [$email, 160])) {
        action_error('Um dos campos ultrapassou o tamanho permitido.', 'clients');
    }
    if ($id && find_client($pdo, $id) === null) {
        action_error('Cliente não encontrado.', 'clients');
    }
    if (cpf_in_use($pdo, $cpf, $id)) {
        action_error('CPF já cadastrado.', 'clients');
    }

    $pets = posted_pets($id);
    $keptPets = array_filter($pets, static fn(array $pet): bool => !$pet['remove']);
    $existingCount = $id ? count(client_pets($pdo, $id)) : 0;
    $removedCount = count(array_filter($pets, static fn(array $pet): bool => $pet['remove']));
    $newCount = count(array_filter($keptPets, static fn(array $pet): bool => $pet['id'] === null));
    if ($existingCount - $removedCount + $newCount < 1) {
        action_error('Cadastre ao menos um pet para o tutor.', 'clients');
    }

    $pdo->beginTransaction();
    if ($id) {
        execute($pdo, 'UPDATE clients SET name = ?, cpf = ?, phone = ?, email = ? WHERE id = ?', [$name, $cpf, $phone, $email ?: null, $id]);
        $clientId = $id;
    } else {
        execute($pdo, 'INSERT INTO clients (name, cpf, phone, email) VALUES (?, ?, ?, ?)', [$name, $cpf, $phone, $email ?: null]);
        $clientId = (int) $pdo->lastInsertId();
    }
    foreach ($pets as $pet) {
        if ($pet['id'] !== null && !pet_belongs_to_client($pdo, $pet['id'], $clientId)) {
            $pdo->rollBack();
            action_error('Um dos pets não pertence a este cliente.', 'clients');
        }
        if ($pet['remove']) {
            if (pet_has_history($pdo, $pet['id'])) {
                $pdo->rollBack();
                action_error("O pet {$pet['name']} possui atendimentos registrados e não pode ser removido.", 'clients', ['selected' => $clientId]);
            }
            execute($pdo, 'DELETE FROM pets WHERE id = ? AND client_id = ?', [$pet['id'], $clientId]);
        } elseif ($pet['id'] !== null) {
            update_pet($pdo, $pet['id'], $clientId, $pet);
        } else {
            insert_pet($pdo, $clientId, $pet);
        }
    }
    $pdo->commit();

    $message = $id ? 'Cadastro do cliente atualizado.' : ($newCount > 1 ? "Cliente e {$newCount} pets cadastrados com sucesso." : 'Cliente e pet cadastrados com sucesso.');
    set_flash($message);
    redirect_to('clients', ['selected' => $clientId]);
}

/**
 * Lê e valida as linhas de pets do formulário (`pets[n][campo]`). Linhas novas totalmente vazias
 * são ignoradas; linhas existentes podem ser marcadas para remoção.
 *
 * @return list<array{id: ?int, name: string, species: string, breed: string, sex: string, notes: string, remove: bool}>
 */
function posted_pets(?int $clientId): array
{
    $rows = $_POST['pets'] ?? [];
    if (!is_array($rows) || count($rows) > MAX_PETS_PER_FORM) {
        action_error('Envie no máximo ' . MAX_PETS_PER_FORM . ' pets por vez.', 'clients');
    }

    $text = static fn(array $row, string $key): string => is_string($row[$key] ?? null) ? trim($row[$key]) : '';
    $pets = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $petId = filter_var($text($row, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $pet = [
            'id' => $petId === false || $clientId === null ? null : $petId,
            'name' => $text($row, 'name'),
            'species' => $text($row, 'species') ?: 'Cão',
            'breed' => $text($row, 'breed'),
            'sex' => $text($row, 'sex') ?: 'Não informado',
            'notes' => $text($row, 'notes'),
            'remove' => $text($row, 'remove') === '1',
        ];
        if ($pet['id'] === null && $pet['name'] === '' && $pet['breed'] === '' && $pet['notes'] === '') {
            continue;
        }
        if ($pet['remove'] && $pet['id'] === null) {
            continue;
        }
        if (!$pet['remove']) {
            if ($pet['name'] === '' || $pet['breed'] === '') {
                action_error('Informe o nome e a raça de cada pet.', 'clients');
            }
            if (!in_array($pet['sex'], PET_SEXES, true)) {
                action_error('Selecione um sexo válido para o pet.', 'clients');
            }
            if (!in_array($pet['species'], PET_SPECIES, true)) {
                action_error('Selecione uma espécie válida para o pet.', 'clients');
            }
            if (!within_lengths([$pet['name'], 100], [$pet['breed'], 100], [$pet['notes'], 255])) {
                action_error('Um dos campos do pet ultrapassou o tamanho permitido.', 'clients');
            }
        }
        $pets[] = $pet;
    }
    return $pets;
}
