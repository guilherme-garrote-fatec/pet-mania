<?php
declare(strict_types=1);

/**
 * Teste de fumaça ponta a ponta: cria um banco SQLite temporário, executa o seed,
 * sobe o servidor embutido do PHP e percorre as telas e ações de todos os módulos.
 *
 * Uso: php tests/smoke.php   (requer pdo_sqlite)
 *
 * Para testar com MySQL/MariaDB, informe um banco vazio com o schema importado:
 *   SMOKE_DB_DSN="mysql:host=127.0.0.1;dbname=pet_mania_test;charset=utf8mb4" DB_USER=... DB_PASSWORD=... php tests/smoke.php
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

date_default_timezone_set('America/Sao_Paulo');
$root = dirname(__DIR__);
$workDir = sys_get_temp_dir() . '/pet-mania-smoke-' . bin2hex(random_bytes(4));
mkdir($workDir);
$dsn = getenv('SMOKE_DB_DSN') ?: 'sqlite:' . $workDir . '/smoke.sqlite';
$serverLog = $workDir . '/server.log';
$env = ['DB_DSN' => $dsn, 'APP_TIMEZONE' => 'America/Sao_Paulo'] + getenv();

$failures = 0;
$checks = 0;
function check(bool $condition, string $label): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "  FALHOU: {$label}\n");
    }
}

// Seed
$seed = proc_open([PHP_BINARY, $root . '/database/seed.php', 'smoke@petmania.local', 'Ângela Teste'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
$seedOutput = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
$seedStatus = proc_close($seed);
if ($seedStatus !== 0 || !preg_match('/Senha temporária: (\S+)/', $seedOutput, $match)) {
    fwrite(STDERR, "Falha ao executar o seed:\n{$seedOutput}\n");
    exit(1);
}
$password = $match[1];

// Servidor
$socket = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
fclose($socket);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root . '/public'], [1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']], $pipes, $root, $env);
register_shutdown_function(static function () use ($server, $workDir): void {
    proc_terminate($server);
    proc_close($server);
    array_map('unlink', glob($workDir . '/*') ?: []);
    rmdir($workDir);
});
$base = "http://127.0.0.1:{$port}/";
for ($attempt = 0; $attempt < 50 && @file_get_contents($base) === false; $attempt++) {
    usleep(100000);
}

$cookies = [];
/**
 * @return array{status: int, location: string, body: string, headers: list<string>}
 */
function request(string $method, string $path, array $data = []): array
{
    global $base, $cookies;
    $headers = ['Cookie: ' . http_build_query($cookies, '', '; ')];
    $options = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'header' => $headers];
    if ($method === 'POST') {
        $options['header'][] = 'Content-Type: application/x-www-form-urlencoded';
        $options['content'] = http_build_query($data);
    }
    $body = (string) file_get_contents($base . $path, false, stream_context_create(['http' => $options]));
    $responseHeaders = $http_response_header ?? [];
    $status = (int) (explode(' ', $responseHeaders[0] ?? 'HTTP/1.1 0')[1] ?? 0);
    $location = '';
    foreach ($responseHeaders as $header) {
        if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $cookie)) {
            $cookies[$cookie[1]] = urldecode($cookie[2]);
        }
        if (preg_match('/^Location: (.*)$/i', $header, $redirect)) {
            $location = trim($redirect[1]);
        }
    }
    return ['status' => $status, 'location' => $location, 'body' => $body, 'headers' => $responseHeaders];
}

function csrf(string $path = ''): string
{
    preg_match('/name="_csrf" value="([^"]+)"/', request('GET', $path)['body'], $match);
    return $match[1] ?? '';
}

/**
 * Envia uma ação e devolve a mensagem exibida após o redirecionamento.
 */
function act(string $action, string $page, array $data = []): string
{
    $response = request('POST', '', ['_csrf' => csrf('?page=' . $page), 'action' => $action, '_page' => $page] + $data);
    $target = request('GET', ltrim($response['location'] ?: '?page=' . $page, '/'));
    preg_match('/<div class="notice notice--(\w+)"[^>]*>([^<]*)/', $target['body'], $match);
    return isset($match[1]) ? $match[1] . ': ' . html_entity_decode($match[2]) : '(sem aviso)';
}

function execute_sql(string $sql, array $params = []): void
{
    db_value('SELECT 1');
    $GLOBALS['smokePdo']->prepare($sql)->execute($params);
}

function db_value(string $sql, array $params = []): mixed
{
    global $dsn;
    static $pdo = null;
    $pdo ??= new PDO($dsn, getenv('DB_USER') ?: null, getenv('DB_PASSWORD') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $GLOBALS['smokePdo'] = $pdo;
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}

echo "Autenticação\n";
check(str_contains(request('GET', '?page=finance')['body'], 'Acesse sua conta'), 'páginas exigem login');
check(str_starts_with(act('login', 'overview', ['email' => 'smoke@petmania.local', 'password' => 'errada']), 'error: E-mail ou senha'), 'senha incorreta é rejeitada');
check(act('save_product', 'products', ['name' => 'X', 'category' => 'Higiene', 'price' => '1', 'cost' => '0', 'stock' => '1']) === 'error: Entre no sistema para continuar.', 'ações exigem login');
check(act('save_user', 'users', ['name' => 'Equipe', 'email' => 'equipe@petmania.local', 'role' => 'Atendente', 'password' => 'SenhaForte123!', 'password_confirmation' => 'SenhaForte123!']) === 'error: Entre no sistema para continuar.', 'cadastro de usuário exige login');
check(act('login', 'overview', ['email' => 'smoke@petmania.local', 'password' => $password]) === 'success: Bem-vinda(o) de volta!', 'login com a senha do seed');
$rejected = request('POST', '', ['_csrf' => 'invalido', 'action' => 'save_product', '_page' => 'products']);
check($rejected['status'] === 303, 'token CSRF inválido é rejeitado');
request('GET', '?page=overview');

echo "Páginas e modais\n";
foreach (['overview', 'schedule', 'orders', 'clients', 'products', 'services', 'sales', 'finance', 'reports', 'users'] as $page) {
    $response = request('GET', '?page=' . $page);
    check($response['status'] === 200 && str_contains($response['body'], 'nav-item--active'), "página {$page} renderiza");
}
$overview = request('GET', '?page=overview')['body'];
check(str_contains($overview, 'Olá, Ângela!') && str_contains($overview, '<span class="avatar">ÂT</span>'), 'saudação e iniciais com acentos');
check(preg_match('/<span>(Jan|Fev|Mar|Abr|Mai|Jun|Jul|Ago|Set|Out|Nov|Dez)<\/span>/', $overview) === 1, 'meses do gráfico em português');
foreach (['appointment', 'order', 'client', 'product', 'service', 'sale', 'transaction', 'user'] as $modal) {
    check(str_contains(request('GET', '?page=overview&modal=' . $modal)['body'], '<dialog class="modal"'), "modal {$modal} renderiza");
}
check(!str_contains(request('GET', '?page=schedule&modal=appointment&date[]=x&q[]=y')['body'], 'value="Array"'), 'parâmetros em array são ignorados');
check(request('GET', '?page=inexistente')['status'] === 200, 'página desconhecida cai na visão geral');

echo "Usuários\n";
check(act('save_user', 'users', ['name' => 'Carla Santos', 'email' => 'equipe@petmania.local', 'role' => 'Atendente', 'password' => 'SenhaForte123!', 'password_confirmation' => 'senha-diferente']) === 'error: A confirmação da senha não confere.', 'confirmação de senha divergente é rejeitada');
check(act('save_user', 'users', ['name' => 'Carla Santos', 'email' => 'equipe@petmania.local', 'role' => 'Atendente', 'password' => 'curta', 'password_confirmation' => 'curta']) === 'error: A senha deve ter pelo menos 12 caracteres.', 'senha curta é rejeitada');
check(act('save_user', 'users', ['name' => 'Carla Santos', 'email' => 'equipe@petmania.local', 'role' => 'Outro', 'password' => 'SenhaForte123!', 'password_confirmation' => 'SenhaForte123!']) === 'error: Selecione um perfil válido.', 'perfil não permitido é rejeitado');
check(act('save_user', 'users', ['name' => 'Carla Santos', 'email' => 'EQUIPE@petmania.local', 'role' => 'Atendente', 'password' => 'SenhaForte123!', 'password_confirmation' => 'SenhaForte123!']) === 'success: Usuário cadastrado com sucesso.', 'cadastra usuário com perfil e senha confirmada');
$newUserHash = (string) db_value("SELECT password_hash FROM users WHERE email = 'equipe@petmania.local'");
check(password_verify('SenhaForte123!', $newUserHash), 'senha de usuário é armazenada com hash');
check(db_value("SELECT role FROM users WHERE email = 'equipe@petmania.local'") === 'Atendente', 'perfil selecionado é armazenado');
check(act('save_user', 'users', ['name' => 'Gestora', 'email' => 'gestora@petmania.local', 'role' => 'Administradora', 'password' => 'SenhaForte123!', 'password_confirmation' => 'SenhaForte123!']) === 'success: Usuário cadastrado com sucesso.', 'cadastra usuário com perfil administradora');
check(db_value("SELECT role FROM users WHERE email = 'gestora@petmania.local'") === 'Administradora', 'perfil administradora é armazenado');
check(act('save_user', 'users', ['name' => 'Carla', 'email' => 'carla@petmania.local', 'role' => 'Atendente', 'password' => 'SenhaForte123!', 'password_confirmation' => 'SenhaForte123!']) === 'success: Usuário cadastrado com sucesso.', 'cadastra funcionária para seleção nos formulários');
check(act('save_user', 'users', ['name' => 'Eliane', 'email' => 'eliane@petmania.local', 'role' => 'Atendente', 'password' => 'SenhaForte123!', 'password_confirmation' => 'SenhaForte123!']) === 'success: Usuário cadastrado com sucesso.', 'cadastra outra funcionária para seleção nos formulários');
$carlaStaffId = (int) db_value("SELECT id FROM users WHERE name = 'Carla'");
$elianeStaffId = (int) db_value("SELECT id FROM users WHERE name = 'Eliane'");
check(str_contains(request('GET', '?page=users')['body'], 'Carla Santos'), 'lista o usuário cadastrado');
check(act('save_user', 'users', ['name' => 'Outra Conta', 'email' => 'equipe@petmania.local', 'role' => 'Atendente', 'password' => 'SenhaForte123!', 'password_confirmation' => 'SenhaForte123!']) === 'error: Este e-mail já está cadastrado.', 'e-mail duplicado é rejeitado sem distinção de maiúsculas');

echo "Clientes\n";
$pet = static fn(string $name, string $breed, string $sex = 'Fêmea', string $species = 'Cão'): array => ['name' => $name, 'breed' => $breed, 'sex' => $sex, 'species' => $species, 'notes' => ''];
check(act('save_client', 'clients', ['name' => 'Joana Prado', 'cpf' => '12345678909', 'phone' => '(11) 90000-0000', 'email' => '', 'pets' => [$pet('Pipoca', 'SRD')]]) === 'success: Cliente e pet cadastrados com sucesso.', 'cadastra cliente com pet');
$clientId = (int) db_value("SELECT id FROM clients WHERE name = 'Joana Prado'");
$petId = (int) db_value('SELECT id FROM pets WHERE client_id = ?', [$clientId]);
check(db_value('SELECT cpf FROM clients WHERE id = ?', [$clientId]) === '123.456.789-09', 'CPF gravado formatado');
check(act('save_client', 'clients', ['name' => 'Outro Tutor', 'cpf' => '123.456.789-09', 'phone' => '1', 'pets' => [$pet('Rex', 'SRD')]]) === 'error: CPF já cadastrado.', 'CA01: bloqueia CPF duplicado');
check(act('save_client', 'clients', ['name' => 'Outro Tutor', 'cpf' => '123.456.789-00', 'phone' => '1', 'pets' => [$pet('Rex', 'SRD')]]) === 'error: Informe um CPF válido.', 'rejeita CPF inválido');
check(act('save_client', 'clients', ['name' => 'Sem CPF', 'phone' => '1', 'pets' => [$pet('Rex', 'SRD')]]) === 'error: Informe o CPF.', 'TC01: exige CPF');
check(str_starts_with(act('save_client', 'clients', ['name' => 'Sem Pet', 'cpf' => '52998224725', 'phone' => '1']), 'error:'), 'TC02: cliente novo exige pet');
check(act('save_client', 'clients', ['name' => 'Família Grande', 'cpf' => '100.000.001-08', 'phone' => '(18) 3333-0000', 'pets' => [$pet('Thor', 'Labrador', 'Macho'), $pet('Nina', 'Persa', 'Fêmea', 'Gato'), ['name' => '', 'breed' => '', 'notes' => ''], $pet('Fred', 'SRD', 'Macho')]]) === 'success: Cliente e 3 pets cadastrados com sucesso.', 'cadastra vários pets no mesmo cadastro');
$bigFamily = (int) db_value("SELECT id FROM clients WHERE name = 'Família Grande'");
check((int) db_value('SELECT COUNT(*) FROM pets WHERE client_id = ?', [$bigFamily]) === 3, 'três pets gravados e linha vazia ignorada');
check(db_value("SELECT species FROM pets WHERE name = 'Nina'") === 'Gato', 'espécie do pet gravada');
check(str_starts_with(act('save_client', 'clients', ['name' => 'Com Pet Incompleto', 'cpf' => '10000000280', 'phone' => '1', 'pets' => [['name' => 'Sem raça', 'breed' => '']]]), 'error: Informe o nome e a raça'), 'pet sem raça é rejeitado');
check(str_starts_with(act('save_client', 'clients', ['id' => $clientId, 'name' => 'Joana Prado', 'cpf' => '12345678909', 'phone' => '1', 'pets' => [['id' => $petId] + $pet('Pipoca', 'SRD'), $pet('Bolt', 'SRD', 'Inválido')]]), 'error:'), 'sexo inválido é rejeitado');
check(act('save_client', 'clients', ['id' => $clientId, 'name' => 'Joana P. Prado', 'cpf' => '12345678909', 'phone' => '(11) 91111-1111', 'pets' => [['id' => $petId, 'notes' => 'Medrosa'] + $pet('Pipoca', 'SRD'), $pet('Bolt', 'Beagle', 'Macho')]]) === 'success: Cadastro do cliente atualizado.', 'edita cliente, atualiza pet e adiciona outro');
check((int) db_value('SELECT COUNT(*) FROM pets WHERE client_id = ?', [$clientId]) === 2, 'segundo pet gravado');
check(db_value('SELECT notes FROM pets WHERE id = ?', [$petId]) === 'Medrosa', 'observação do pet atualizada');
$boltId = (int) db_value("SELECT id FROM pets WHERE name = 'Bolt'");
check(act('save_client', 'clients', ['id' => $clientId, 'name' => 'Joana P. Prado', 'cpf' => '12345678909', 'phone' => '1', 'pets' => [['id' => $petId] + $pet('Pipoca', 'SRD'), ['id' => $boltId, 'remove' => '1'] + $pet('Bolt', 'Beagle', 'Macho')]]) === 'success: Cadastro do cliente atualizado.', 'remove pet sem histórico');
check((int) db_value('SELECT COUNT(*) FROM pets WHERE id = ?', [$boltId]) === 0, 'pet removido');
check(act('save_client', 'clients', ['id' => $clientId, 'name' => 'Joana P. Prado', 'cpf' => '12345678909', 'phone' => '1', 'pets' => [['id' => $petId, 'remove' => '1'] + $pet('Pipoca', 'SRD')]]) === 'error: Cadastre ao menos um pet para o tutor.', 'tutor não fica sem pets');
check(str_starts_with(act('save_client', 'clients', ['id' => 999999, 'name' => 'X', 'cpf' => '11144477735', 'phone' => '1']), 'error: Cliente não encontrado'), 'edição de cliente inexistente');
check(str_contains(request('GET', '?page=clients&q=' . urlencode('%'))['body'], '0 tutores na busca'), 'curingas de LIKE são escapados');
check(str_contains(request('GET', '?page=clients&q=Pipoca')['body'], 'Joana P. Prado'), 'busca por nome do pet');
check(str_contains(request('GET', '?page=clients&modal=client&id=' . $clientId)['body'], 'name="pets[0][id]"'), 'modal de edição lista os pets existentes');

echo "Serviços e produtos\n";
check(act('save_service', 'services', ['name' => 'Corte de unhas', 'price' => '30', 'cost' => '2', 'duration' => '15']) === 'success: Serviço cadastrado com sucesso.', 'cadastra serviço');
$serviceId = (int) db_value("SELECT id FROM services WHERE name = 'Corte de unhas'");
check(str_starts_with(act('save_service', 'services', ['name' => 'Caro', 'price' => '1e12', 'cost' => '0', 'duration' => '15']), 'error:'), 'valor acima do limite é rejeitado');
check(act('save_product', 'products', ['name' => 'Ração 1kg', 'category' => 'Alimentação', 'price' => '25.50', 'cost' => '15', 'stock' => '10']) === 'success: Produto adicionado ao catálogo.', 'cadastra produto');
$productId = (int) db_value("SELECT id FROM products WHERE name = 'Ração 1kg'");
check(str_starts_with(act('save_product', 'products', ['name' => 'X', 'category' => 'Higiene', 'price' => '0', 'cost' => '0', 'stock' => '1']), 'error:'), 'preço zero é rejeitado');

echo "Agenda\n";
$date = date('Y-m-d', strtotime('+3 days'));
$appointment = ['client_id' => $clientId, 'pet_id' => $petId, 'service_id' => $serviceId, 'date' => $date, 'time' => '11:00', 'professional_id' => (string) $carlaStaffId];
check(str_contains(request('GET', '?page=schedule&modal=appointment')['body'], 'name="professional_id"') && str_contains(request('GET', '?page=schedule&modal=appointment')['body'], 'Carla'), 'agendamento oferece funcionários cadastrados');
check(act('save_appointment', 'schedule', ['professional_id' => '999999'] + $appointment) === 'error: Selecione um funcionário cadastrado.', 'rejeita funcionário inexistente no agendamento');
check(act('save_appointment', 'schedule', $appointment) === 'success: Agendamento criado com sucesso.', 'cria agendamento');
check(act('save_appointment', 'schedule', $appointment) === 'error: Horário indisponível para este profissional.', 'CA03: impede horário duplicado para o mesmo profissional');
check(act('save_appointment', 'schedule', ['professional_id' => (string) $elianeStaffId] + $appointment) === 'success: Agendamento criado com sucesso.', 'TC06: permite o mesmo horário para outro profissional');
execute_sql("DELETE FROM appointments WHERE professional = 'Eliane' AND appointment_date = ?", [$date]);
check(act('save_appointment', 'schedule', ['pet_id' => (int) db_value('SELECT MIN(id) FROM pets')] + $appointment + ['time' => '12:00']) === 'error: O pet selecionado não pertence a este cliente.', 'valida o dono do pet');
$appointmentId = (int) db_value('SELECT id FROM appointments WHERE client_id = ? AND appointment_date = ?', [$clientId, $date]);
check(act('save_appointment', 'schedule', ['id' => $appointmentId, 'time' => '11:30'] + $appointment) === 'success: Agendamento atualizado.', 'edita agendamento');
check(act('complete_appointment', 'schedule', ['id' => $appointmentId]) === 'success: Atendimento concluído. Registre o pagamento quando receber.', 'conclui atendimento sem lançar financeiro');
check((int) db_value("SELECT COUNT(*) FROM transactions WHERE description LIKE 'Serviço · Corte de unhas · Pipoca'") === 0, 'atendimento concluído sem pagamento não gera receita');
check((int) db_value("SELECT COUNT(*) FROM transactions WHERE description LIKE 'Insumos · Pipoca' OR description LIKE 'Comissão · Carla'") === 0, 'atendimento concluído sem pagamento não gera custos ou comissão');
$unpaidReport = request('GET', '?page=reports&period=month&type=Receita')['body'];
check(!str_contains($unpaidReport, 'Serviço · Corte de unhas · Pipoca') && !str_contains($unpaidReport, 'Corte de unhas'), 'relatório não inclui receita ou serviço de atendimento ainda não pago');
check(str_contains(request('GET', '?page=schedule&date=' . $date)['body'], 'Pagamento pendente'), 'agenda mostra pagamento pendente após conclusão');
check(act('pay_appointment', 'schedule', ['id' => $appointmentId]) === 'success: Pagamento registrado e financeiro atualizado.', 'registra pagamento de atendimento concluído');
check((int) db_value("SELECT COUNT(*) FROM transactions WHERE description IN ('Serviço · Corte de unhas · Pipoca', 'Insumos · Pipoca', 'Comissão · Carla') AND transaction_date = (SELECT paid_at FROM appointments WHERE id = ?)", [$appointmentId]) === 3, 'pagamento gera receita, custo e comissão na data do recebimento');
$paidReport = request('GET', '?page=reports&period=month&type=Receita')['body'];
check(str_contains($paidReport, 'Serviço · Corte de unhas · Pipoca') && str_contains($paidReport, 'Corte de unhas'), 'relatório passa a incluir valores do atendimento após o pagamento');
check((float) db_value("SELECT value FROM transactions WHERE description = 'Comissão · Carla' AND transaction_date = (SELECT paid_at FROM appointments WHERE id = ?)", [$appointmentId]) === 4.5, 'comissão de 15%');
check((int) db_value('SELECT COUNT(*) FROM appointments WHERE id = ? AND paid_at IS NOT NULL', [$appointmentId]) === 1, 'data do pagamento fica registrada no agendamento');
check(act('pay_appointment', 'schedule', ['id' => $appointmentId]) === 'error: Somente atendimentos concluídos e ainda não pagos podem receber pagamento.', 'não registra pagamento duas vezes');
check(act('complete_appointment', 'schedule', ['id' => $appointmentId]) === 'error: Este agendamento não pode ser concluído.', 'não conclui duas vezes');
check(str_starts_with(act('save_appointment', 'schedule', ['id' => $appointmentId, 'time' => '16:00'] + $appointment), 'error: Somente agendamentos pendentes'), 'não edita agendamento concluído');
check(str_contains(request('GET', '?page=schedule&modal=appointment&id=' . $appointmentId)['body'], '>Novo agendamento</h2>'), 'modal não carrega agendamento concluído');
act('save_appointment', 'schedule', ['time' => '14:00'] + $appointment);
$pendingId = (int) db_value("SELECT id FROM appointments WHERE appointment_date = ? AND status = 'Agendado' AND professional = 'Carla'", [$date]);
check(act('pay_appointment', 'schedule', ['id' => $pendingId]) === 'error: Somente atendimentos concluídos e ainda não pagos podem receber pagamento.', 'não permite pagar atendimento ainda não concluído');
check(act('cancel_appointment', 'schedule', ['id' => $pendingId]) === 'success: Agendamento cancelado.', 'cancela agendamento');
check(act('cancel_appointment', 'schedule', ['id' => $pendingId]) === 'error: Somente agendamentos pendentes podem ser cancelados.', 'não cancela duas vezes');
check(str_contains(request('GET', '?page=schedule&date=' . $date . '&status=Cancelado')['body'], '1 atendimento(s)'), 'filtro de status da agenda');
$linkedAppointment = ['client_id' => $clientId, 'pet_id' => $petId, 'service_id' => $serviceId, 'professional_id' => (string) $carlaStaffId, 'date' => date('Y-m-d', strtotime('+4 days')), 'time' => '12:00'];
check(act('save_appointment', 'schedule', $linkedAppointment) === 'success: Agendamento criado com sucesso.', 'cria agendamento para integrar com OS');
$linkedAppointmentId = (int) db_value('SELECT MAX(id) FROM appointments WHERE client_id = ?', [$clientId]);
check(str_contains(request('GET', '?page=schedule&date=' . $linkedAppointment['date'])['body'], 'name="action" value="create_order_from_appointment"'), 'agenda oferece criar OS a partir do atendimento');

echo "Vendas e financeiro\n";
check(act('save_sale', 'sales', ['product_id' => $productId, 'quantity' => '4', 'client' => '']) === 'success: Venda registrada e estoque atualizado.', 'registra venda');
check((int) db_value('SELECT stock FROM products WHERE id = ?', [$productId]) === 6, 'baixa o estoque');
check(act('save_sale', 'sales', ['product_id' => $productId, 'quantity' => '7']) === 'error: Estoque insuficiente para a quantidade solicitada.', 'impede venda sem estoque');
check(act('delete_product', 'products', ['id' => $productId]) === 'error: Este produto possui vendas registradas e não pode ser removido.', 'protege produto com vendas');
check(act('save_transaction', 'finance', ['type' => 'Custo', 'date' => date('Y-m-d'), 'description' => '=HYPERLINK("x")', 'value' => '12.34']) === 'success: Lançamento financeiro registrado.', 'cria lançamento manual');
$transactionId = (int) db_value('SELECT id FROM transactions WHERE is_manual = 1');
check(act('save_transaction', 'finance', ['id' => $transactionId, 'type' => 'Custo', 'date' => date('Y-m-d'), 'description' => '=HYPERLINK("x")', 'value' => '20']) === 'success: Lançamento financeiro atualizado.', 'edita lançamento manual');
$automaticId = (int) db_value('SELECT id FROM transactions WHERE is_manual = 0');
check(act('delete_transaction', 'finance', ['id' => $automaticId]) === 'error: Lançamentos automáticos não podem ser removidos.', 'protege lançamento automático');
check(act('save_transaction', 'finance', ['id' => $automaticId, 'type' => 'Custo', 'description' => 'x', 'value' => '1']) === 'error: Lançamento manual não encontrado.', 'não edita lançamento automático');

echo "Ordens de serviço\n";
$osLabel = static fn(int $id): string => 'OS #' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
$stockBefore = (int) db_value('SELECT stock FROM products WHERE id = ?', [$productId]);
$order = ['client_id' => $clientId, 'pet_id' => $petId, 'professional_id' => (string) $carlaStaffId, 'notes' => 'Retira às 18h', 'items' => [['item' => 'service:' . $serviceId, 'quantity' => '1'], ['item' => 'product:' . $productId, 'quantity' => '2'], ['item' => '', 'quantity' => '1']]];
check(str_ends_with(act('save_order', 'orders', $order), 'aberta com sucesso.'), 'abre OS com serviço e produto');
$orderId = (int) db_value('SELECT MAX(id) FROM service_orders');
check(str_contains(request('GET', '?page=orders&modal=order&id=' . $orderId)['body'], 'name="professional_id"') && str_contains(request('GET', '?page=orders&modal=order&id=' . $orderId)['body'], 'Carla'), 'OS oferece funcionários cadastrados');
check((int) db_value('SELECT COUNT(*) FROM service_order_items WHERE order_id = ?', [$orderId]) === 2, 'OS grava os dois itens e ignora linha vazia');
check((float) db_value('SELECT total FROM service_orders WHERE id = ?', [$orderId]) === 81.0, 'total da OS = 30 + 2 × 25,50');
check((int) db_value('SELECT stock FROM products WHERE id = ?', [$productId]) === $stockBefore, 'OS aberta ainda não baixa o estoque');
check(act('save_order', 'orders', ['professional_id' => ''] + $order) === 'error: Selecione o funcionário responsável pelos serviços.', 'OS com serviço exige profissional');
check(act('save_order', 'orders', ['professional_id' => '999999'] + $order) === 'error: Selecione um funcionário cadastrado.', 'rejeita funcionário inexistente na OS');
check(act('save_order', 'orders', ['pet_id' => ''] + $order) === 'error: Selecione o pet que receberá os serviços.', 'OS com serviço exige pet');
check(act('save_order', 'orders', ['items' => [['item' => 'product:' . $productId, 'quantity' => '999']]] + $order) === 'error: Estoque insuficiente para um dos produtos da ordem.', 'OS valida o estoque');
check(act('save_order', 'orders', ['items' => [['item' => 'x:1', 'quantity' => '1']]] + $order) === 'error: Selecione itens válidos para a ordem de serviço.', 'OS rejeita item inválido');
check(act('save_order', 'orders', ['items' => []] + $order) === 'error: Adicione ao menos um serviço ou produto à ordem.', 'OS exige itens');
check(act('save_order', 'orders', ['client_id' => $bigFamily] + $order) === 'error: O pet selecionado não pertence a este cliente.', 'OS valida o dono do pet');
check(act('save_order', 'orders', ['client_id' => $bigFamily, 'pet_id' => '', 'professional_id' => '', 'items' => [['item' => 'product:' . $productId, 'quantity' => '1']]] + $order) === 'success: ' . $osLabel($orderId + 1) . ' aberta com sucesso.', 'OS somente com produtos não exige pet');
$productOnlyOrder = $orderId + 1;
check(str_contains(request('GET', '?page=orders&modal=order&id=' . $orderId)['body'], 'value="product:' . $productId . '" data-price="25.50" data-stock="6" selected'), 'modal carrega a OS aberta para edição');
check(act('save_order', 'orders', ['id' => $orderId, 'items' => [['item' => 'service:' . $serviceId, 'quantity' => '1'], ['item' => 'product:' . $productId, 'quantity' => '3']]] + $order) === 'success: ' . $osLabel($orderId) . ' atualizada.', 'edita OS aberta');
check((float) db_value('SELECT total FROM service_orders WHERE id = ?', [$orderId]) === 106.5, 'total recalculado após edição');
$ordersPage = request('GET', '?page=orders&status=Aberta')['body'];
check(str_contains($ordersPage, 'Corte de unhas') && str_contains($ordersPage, 'Ração 1kg'), 'lista de OS mostra serviços e produtos');
check(str_contains(request('GET', '?page=clients&selected=' . $clientId)['body'], $osLabel($orderId)), 'OS aparece no histórico do cliente');
check(str_ends_with(act('close_order', 'orders', ['id' => $orderId]), 'finalizada. Estoque e financeiro atualizados.'), 'finaliza e recebe a OS');
check((int) db_value('SELECT stock FROM products WHERE id = ?', [$productId]) === $stockBefore - 3, 'finalização baixa o estoque dos produtos');
check((float) db_value("SELECT value FROM transactions WHERE description LIKE 'OS #%' AND type = 'Receita' ORDER BY id DESC LIMIT 1") === 106.5, 'receita da OS lançada');
check((float) db_value("SELECT value FROM transactions WHERE description LIKE 'Insumos e produtos · OS #%' ORDER BY id DESC LIMIT 1") === 47.0, 'custo = insumos (2) + CMV (3 × 15)');
check((float) db_value("SELECT value FROM transactions WHERE description LIKE 'Comissão · Carla · OS #%' ORDER BY id DESC LIMIT 1") === 4.5, 'comissão de 15% somente sobre serviços');
check(act('close_order', 'orders', ['id' => $orderId]) === 'error: Somente ordens de serviço abertas podem ser finalizadas.', 'não finaliza duas vezes');
check(act('save_order', 'orders', ['id' => $orderId] + $order) === 'error: Somente ordens de serviço abertas podem ser editadas.', 'não edita OS finalizada');
check(act('cancel_order', 'orders', ['id' => $orderId]) === 'error: Somente ordens de serviço abertas podem ser canceladas.', 'não cancela OS finalizada');
check(str_ends_with(act('cancel_order', 'orders', ['id' => $productOnlyOrder]), 'cancelada.'), 'cancela OS aberta');
check((int) db_value('SELECT stock FROM products WHERE id = ?', [$productId]) === $stockBefore - 3, 'cancelamento não altera o estoque');

echo "Integração agenda e OS\n";
check(str_starts_with(act('create_order_from_appointment', 'schedule', ['id' => $linkedAppointmentId]), 'success: OS #'), 'cria OS diretamente do agendamento');
$linkedOrderId = (int) db_value('SELECT id FROM service_orders WHERE appointment_id = ?', [$linkedAppointmentId]);
$linkedOrderLabel = $osLabel($linkedOrderId);
$linkedOrderForm = request('GET', '?page=orders&modal=order&id=' . $linkedOrderId)['body'];
check(str_contains($linkedOrderForm, 'name="professional_id" disabled') && !str_contains($linkedOrderForm, 'name="professional"'), 'OS vinculada exibe funcionário herdado sem campo de texto');
check((int) db_value('SELECT COUNT(*) FROM service_order_items WHERE order_id = ? AND service_id = ?', [$linkedOrderId, $serviceId]) === 1, 'OS herda o serviço do agendamento');
check((int) db_value('SELECT client_id FROM service_orders WHERE id = ?', [$linkedOrderId]) === $clientId, 'OS herda o cliente do agendamento');
check(str_contains(request('GET', '?page=orders&q=' . urlencode($linkedOrderLabel))['body'], 'Agendamento de ' . date_br($linkedAppointment['date'])), 'OS aponta de volta para o agendamento');
check(str_starts_with(act('create_order_from_appointment', 'schedule', ['id' => $linkedAppointmentId]), 'success: Este agendamento já possui uma OS vinculada.'), 'não duplica OS para o mesmo agendamento');
check((int) db_value('SELECT COUNT(*) FROM service_orders WHERE appointment_id = ?', [$linkedAppointmentId]) === 1, 'vínculo único entre agendamento e OS');
$linkedOrderUpdate = ['id' => $linkedOrderId, 'client_id' => $clientId, 'pet_id' => $petId, 'notes' => 'Adicionado produto', 'items' => [['item' => 'service:' . $serviceId, 'quantity' => '1'], ['item' => 'product:' . $productId, 'quantity' => '1']]];
check(act('save_order', 'orders', $linkedOrderUpdate) === 'success: ' . $linkedOrderLabel . ' atualizada.', 'adiciona itens à OS sem repetir o cadastro do agendamento');
check(act('save_order', 'orders', ['professional' => 'Outra pessoa'] + $linkedOrderUpdate) === 'success: ' . $linkedOrderLabel . ' atualizada.', 'ignora tentativa de alterar funcionário herdado do agendamento');
check(db_value('SELECT professional FROM service_orders WHERE id = ?', [$linkedOrderId]) === 'Carla', 'funcionário da OS vinculada permanece igual ao agendamento');
check(str_starts_with(act('save_order', 'orders', ['items' => [['item' => 'product:' . $productId, 'quantity' => '1']]] + $linkedOrderUpdate), 'error: Mantenha na OS o serviço que originou'), 'impede remover o serviço que originou a OS');
check(str_starts_with(act('save_appointment', 'schedule', ['id' => $linkedAppointmentId] + $linkedAppointment), 'error: Agendamentos vinculados a uma OS não podem ser editados.'), 'bloqueia edição duplicada no agendamento');
check(act('complete_appointment', 'schedule', ['id' => $linkedAppointmentId]) === 'error: Este atendimento está vinculado a uma OS. Conclua-o pela área de Ordens de Serviço.', 'impede concluir por dois fluxos');
check(act('cancel_appointment', 'schedule', ['id' => $linkedAppointmentId]) === 'error: Cancele a OS vinculada para cancelar este agendamento.', 'impede cancelar somente o agendamento vinculado');
check(str_ends_with(act('close_order', 'orders', ['id' => $linkedOrderId]), 'finalizada. Estoque e financeiro atualizados.'), 'finaliza atendimento vinculado pela OS');
check(db_value('SELECT status FROM appointments WHERE id = ?', [$linkedAppointmentId]) === 'Concluído', 'finalização da OS conclui o agendamento');
check(db_value('SELECT paid_at FROM appointments WHERE id = ?', [$linkedAppointmentId]) === date('Y-m-d'), 'finalização da OS marca o agendamento como pago');
check((int) db_value('SELECT COUNT(*) FROM transactions WHERE description LIKE ? OR description = ? OR description = ?', [$linkedOrderLabel . ' · %', 'Insumos e produtos · ' . $linkedOrderLabel, 'Comissão · Carla · ' . $linkedOrderLabel]) === 3, 'gera financeiro uma única vez para a OS vinculada');
check(str_contains(request('GET', '?page=schedule&date=' . $linkedAppointment['date'])['body'], 'Ver ' . $linkedOrderLabel), 'agenda mostra o vínculo para a OS finalizada');
check(act('pay_appointment', 'schedule', ['id' => $linkedAppointmentId]) === 'error: Somente atendimentos concluídos e ainda não pagos podem receber pagamento.', 'impede cobrar novamente pelo agendamento vinculado');

$cancelLinkedAppointment = $linkedAppointment;
$cancelLinkedAppointment['date'] = date('Y-m-d', strtotime('+5 days'));
check(act('save_appointment', 'schedule', $cancelLinkedAppointment) === 'success: Agendamento criado com sucesso.', 'cria segundo agendamento para testar cancelamento integrado');
$cancelLinkedAppointmentId = (int) db_value('SELECT MAX(id) FROM appointments WHERE client_id = ?', [$clientId]);
act('create_order_from_appointment', 'schedule', ['id' => $cancelLinkedAppointmentId]);
$cancelLinkedOrderId = (int) db_value('SELECT id FROM service_orders WHERE appointment_id = ?', [$cancelLinkedAppointmentId]);
check(str_ends_with(act('cancel_order', 'orders', ['id' => $cancelLinkedOrderId]), 'O agendamento também foi cancelado.'), 'cancelar OS também cancela o agendamento');
check(db_value('SELECT status FROM appointments WHERE id = ?', [$cancelLinkedAppointmentId]) === 'Cancelado', 'cancelamento integrado mantém os dois registros consistentes');

check(act('save_client', 'clients', ['id' => $clientId, 'name' => 'Joana P. Prado', 'cpf' => '12345678909', 'phone' => '1', 'pets' => [['id' => $petId, 'remove' => '1'] + $pet('Pipoca', 'SRD'), $pet('Novo', 'SRD')]]) === 'error: O pet Pipoca possui atendimentos registrados e não pode ser removido.', 'pet com histórico não pode ser removido');

echo "Relatórios\n";
$csv = request('GET', '?page=reports&period=year&type=Custo&export=csv');
check(in_array('Content-Type: text/csv; charset=utf-8', $csv['headers'], true), 'exporta CSV');
check(str_contains($csv['body'], "\"'=HYPERLINK(\"\"x\"\")\""), 'CSV neutraliza fórmulas');
check(!str_contains($csv['body'], ';Receita;'), 'CSV respeita o filtro de tipo');
check(act('delete_transaction', 'finance', ['id' => $transactionId]) === 'success: Lançamento manual removido.', 'remove lançamento manual');
check(str_contains(request('GET', '?page=reports&period=quarter')['body'], 'Últimos 3 meses'), 'filtro de período');

echo "Sessão\n";
act('logout', 'overview');
check(str_contains(request('GET', '?page=overview')['body'], 'Acesse sua conta'), 'logout encerra a sessão');

$log = (string) file_get_contents($serverLog);
check(preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse)/', $log) !== 1, 'servidor sem avisos ou erros do PHP');
if (preg_match_all('/PHP (Warning|Notice|Deprecated|Fatal error|Parse error).*/', $log, $matches)) {
    fwrite(STDERR, implode("\n", array_unique($matches[0])) . "\n");
}

printf("\n%d verificações, %d falha(s).\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
