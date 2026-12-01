# Pet Mania

Sistema web de gestão para pet shop, implementado com PHP 8.2+, HTML semântico,
CSS e JavaScript puros. O diretório [`figma/`](./figma/) contém o protótipo
original usado como referência visual e permanece separado da aplicação PHP.

## Funcionalidades

- Autenticação por sessão com `password_hash()` / `password_verify()`.
- Agenda: cadastro, edição, pesquisa por data/status, conclusão, registro de pagamento e cancelamento,
  com bloqueio de horário duplicado para o mesmo profissional e criação de OS vinculada.
- Ordens de Serviço: uma OS reúne serviços (para um pet) e produtos comprados pelo cliente;
  pode ser criada a partir de um agendamento, aproveitando seus dados, e, ao ser finalizada, atualiza
  o atendimento, baixa o estoque e lança receita, custos e comissão no financeiro.
- Clientes e pets: tutor com CPF único e validado, vários pets no mesmo cadastro (espécie, raça,
  sexo e observações), edição/remoção de pets sem histórico, atendimentos e OS do cliente.
- Produtos: pesquisa, estoque, preço, custo, margem, edição e remoção protegida.
- Serviços: cadastro, edição e ativação/desativação.
- Vendas: gravação transacional, baixa de estoque e lançamentos financeiros.
- Financeiro: receitas, custos, comissões, lançamentos manuais editáveis e CSV.
- Relatórios por período com indicadores calculados a partir dos registros reais.
- Usuários: cadastro de novos acessos na área autenticada, com senha protegida por hash.
- Proteção CSRF nos formulários, consultas preparadas via PDO e saída escapada.
- Layout responsivo para desktop, tablet e celular.

## Requisitos

- PHP 8.2 ou superior com PDO e o driver `pdo_mysql` para MySQL/MariaDB.
- MySQL 8+ ou MariaDB 10.5+.
- `pdo_sqlite` é opcional e pode ser usado para desenvolvimento local.

Não há dependências npm, etapas de compilação ou bibliotecas de frontend.

## Configuração com MySQL ou MariaDB

1. Crie um banco de dados e um usuário dedicado. Exemplo:

   ```sql
   CREATE DATABASE pet_mania CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'petmania'@'localhost' IDENTIFIED BY 'defina-uma-senha-forte';
   GRANT ALL PRIVILEGES ON pet_mania.* TO 'petmania'@'localhost';
   ```

2. Copie `.env.example` para `.env` e configure host, banco, usuário e senha.
   O `.env` é carregado pela aplicação e não deve ser publicado.
3. Importe o esquema:

   ```sh
   mysql -u petmania -p pet_mania < database/schema.sql
   ```

4. Crie a conta inicial e os dados de demonstração:

   ```sh
   php database/seed.php
   ```

   O comando imprime uma senha aleatória uma única vez. Guarde-a para entrar;
   o sistema não mantém uma senha padrão pública.
5. Inicie o servidor local:

   ```sh
   php -S localhost:8000 -t public
   ```

   Acesse `http://localhost:8000`.

Se desejar escolher o e-mail/nome do usuário inicial, passe-os ao comando de
seed: `php database/seed.php admin@petmania.local "Nome da administradora"`.
Depois de entrar, acesse **Usuários** no menu para cadastrar outros acessos. As contas
cadastradas podem ser identificadas como **Administradora** ou **Atendente**; por enquanto,
ambos os perfis têm as mesmas permissões no sistema.

## Observações de operação

- Para atendimentos sem OS, a conclusão é independente do recebimento. Use “Marcar pago” na
  agenda para lançar a receita, os custos e a comissão; somente então o
  atendimento entra no financeiro. A data dos lançamentos é a data do pagamento.
- Ao criar uma OS pelo agendamento, cliente, pet, profissional e serviço são vinculados.
  Finalizar ou cancelar a OS também atualiza o agendamento; o recebimento deve ser feito
  somente pela OS para evitar lançamentos duplicados.
- Os campos de funcionário na agenda e nas OS usam a lista de contas cadastradas em
  **Usuários**. Cadastre ali cada funcionário antes de selecioná-lo; OS vinculadas mantêm
  o funcionário herdado do agendamento.
- Somente agendamentos pendentes (`Agendado`) podem ser editados ou cancelados.
- A venda reduz o estoque na mesma transação que grava a venda e o financeiro.
- Lançamentos financeiros automáticos são somente leitura; os manuais podem ser
  editados e removidos.
- Produtos vinculados a vendas não podem ser removidos para preservar o histórico.
- Os dados iniciais de demonstração são opcionais e podem ser alterados/excluídos
  conforme as restrições de integridade.
- Em produção, configure HTTPS e use `public/` como document root. Não exponha
  o diretório raiz do projeto ao servidor web.

### Atualização de bancos existentes

Em bancos criados antes das Ordens de Serviço (CPF, espécie/observações do pet e tabelas
`service_orders`/`service_order_items`), aplique uma única vez:

```sh
mysql -u petmania -p pet_mania < database/migrations/2026-11-30-ordens-de-servico.sql
```

Clientes antigos ficam sem CPF até a próxima edição do cadastro, quando o campo passa a ser exigido.

Em bancos que já possuem Ordens de Serviço, aplique também a integração com a agenda, uma única vez:

```sh
mysql -u petmania -p pet_mania < database/migrations/2026-11-30-integracao-agenda-os.sql
```

Essa migração deve ser aplicada após `2026-11-30-ordens-de-servico.sql`.

Em bancos criados antes do controle de pagamentos, aplique uma única vez:

```sql
ALTER TABLE appointments ADD COLUMN paid_at DATE NULL;
UPDATE appointments SET paid_at = appointment_date WHERE status = 'Concluído';
```

Os atendimentos já concluídos são considerados pagos porque a versão anterior
lançava o financeiro automaticamente ao concluí-los.

## Estrutura

A aplicação é organizada em um núcleo compartilhado e em módulos por área de
negócio. Cada módulo concentra consultas, regras e telas da sua área.

```text
app/
  bootstrap.php        # Carrega o núcleo, o .env, o fuso horário e a sessão
  core/
    auth.php           # Usuário logado, login e logout
    database.php       # Conexão PDO e helpers de consulta
    env.php            # Leitura do arquivo .env
    format.php         # Escape HTML, moeda, datas e textos UTF-8
    http.php           # URLs, redirecionamentos e leitura segura da query string
    modules.php        # Registro de módulos, ações e formulários
    router.php         # Fluxo da requisição e despacho das ações POST
    session.php        # Sessão, CSRF e mensagens flash
    validation.php     # Validação dos dados enviados nos formulários
  ui/
    components.php     # Componentes HTML reutilizáveis
    icons.php          # Ícones SVG
    layout.php         # Login, layout autenticado, modal e página de erro
  modules/
    overview/          # Visão geral (painel inicial)
    schedule/          # Agenda
    orders/            # Ordens de Serviço (serviços + produtos do cliente)
    clients/           # Clientes & Pets
    products/          # Produtos e estoque
    services/          # Serviços
    sales/             # Vendas
    finance/           # Financeiro
    reports/           # Relatórios e exportação CSV
    users/              # Cadastro de acessos ao sistema
database/
  schema.sql           # Esquema MySQL/MariaDB
  migrations/          # Scripts de atualização de bancos existentes
  seed.php             # Criação da conta inicial e dados de demonstração
public/
  index.php            # Único ponto de entrada (document root)
  assets/css/          # Estilos responsivos
  assets/js/           # Interações Vanilla JS
tests/
  smoke.php            # Teste ponta a ponta de todos os módulos
```

Cada módulo segue o mesmo formato:

```text
app/modules/<nome>/
  module.php           # Definição: menu, página, ações, formulários e exportações
  repository.php       # Consultas ao banco usadas pelo módulo (e por outros)
  actions.php          # Ações POST: validação, gravação e redirecionamento
  views.php            # Página e campos dos formulários em modal
```

### Criando um novo módulo

1. Crie `app/modules/<nome>/module.php` devolvendo a definição do módulo:

   ```php
   <?php
   declare(strict_types=1);

   require_once __DIR__ . '/repository.php';
   require_once __DIR__ . '/actions.php';
   require_once __DIR__ . '/views.php';

   return [
       'label' => 'Fornecedores',         // título no menu e na página
       'icon' => 'box',                   // ícone de app/ui/icons.php
       'render' => 'render_suppliers',    // fn(PDO $pdo, array $user): string
       'actions' => [                     // ações POST: fn(PDO $pdo): never
           'save_supplier' => 'save_supplier_action',
       ],
       'forms' => [                       // abertos com ?modal=supplier[&id=N]
           'supplier' => [
               'title' => 'Novo fornecedor',
               'description' => 'Cadastre um fornecedor.',
               'action' => 'save_supplier',
               'render' => 'render_supplier_form', // fn(PDO $pdo, ?array $record): string
               'load' => 'find_supplier',          // fn(PDO $pdo, int $id): ?array
           ],
       ],
       'exports' => [],                   // ?export=<formato>: fn(PDO $pdo): never
   ];
   ```

2. Adicione o nome do módulo à constante `APP_MODULES` em `app/bootstrap.php`
   (a ordem da lista é a ordem do menu).

As ações recebem o token CSRF e a autenticação já verificados pelo roteador.

## Verificações

Validar a sintaxe PHP:

```sh
find app database public tests -name '*.php' -exec php -l {} \;
```

Executar o teste ponta a ponta (cria um banco SQLite temporário, executa o
seed, sobe o servidor embutido e percorre telas e ações de todos os módulos):

```sh
php tests/smoke.php
```

Para executá-lo contra MySQL/MariaDB, use um banco vazio com o esquema
importado:

```sh
SMOKE_DB_DSN="mysql:host=127.0.0.1;dbname=pet_mania_test;charset=utf8mb4" \
DB_USER=petmania DB_PASSWORD=sua-senha php tests/smoke.php
```
