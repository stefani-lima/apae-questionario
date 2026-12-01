<?php
declare(strict_types=1);

/*
 * Instalação / atualização do banco.
 *   php scripts/migrate.php
 *
 * 1. Cria as tabelas (database/schema.sql, idempotente).
 * 2. Aplica migrações de dados únicas (ex.: troca das perguntas de dez/2026).
 * 3. Insere as perguntas padrão se não houver nenhuma (database/seed.sql).
 * 4. Cria o primeiro administrador se não houver usuários.
 *    Usa ADMIN_NOME / ADMIN_EMAIL / ADMIN_SENHA do ambiente; sem elas, pergunta no terminal.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Models\Usuario;

$db = null;
for ($tentativa = 1; $tentativa <= 10; $tentativa++) {
    try {
        if (Database::criarBancoSeNaoExistir()) {
            echo "Banco de dados criado.\n";
        }
        $db = Database::conexao();
        break;
    } catch (PDOException $erro) {
        if (preg_match('/password authentication failed|senha falhou|autentica/ui', $erro->getMessage())) {
            fwrite(STDERR, "Usuário ou senha do PostgreSQL incorretos. Confira DB_USER e DB_PASSWORD no arquivo .env.\n");
            exit(1);
        }
        fwrite(STDERR, "Banco indisponível (tentativa $tentativa/10): {$erro->getMessage()}\n");
        sleep(3);
    }
}
if ($db === null) {
    fwrite(STDERR, "Não foi possível conectar ao banco.\n");
    exit(1);
}

$db->exec(file_get_contents(BASE_PATH . '/database/schema.sql'));
echo "Tabelas verificadas.\n";

/*
 * Migração única "avaliacao-institucional-2026-12" (pedido da coordenação, dez/2026):
 * apaga TODAS as avaliações gravadas e troca as perguntas pelas do documento
 * "Avaliação Institucional" (database/seed.sql). Roda uma vez por banco; depois
 * fica registrada na tabela `migracoes` e não repete.
 */
$migracao = 'avaliacao-institucional-2026-12';
$aplicada = $db->prepare('SELECT 1 FROM migracoes WHERE nome = :nome');
$aplicada->execute(['nome' => $migracao]);
if (!$aplicada->fetchColumn()) {
    $db->beginTransaction();
    try {
        $db->exec('TRUNCATE respostas, envios RESTART IDENTITY');
        $db->exec('DELETE FROM perguntas');
        $db->exec("SELECT setval(pg_get_serial_sequence('perguntas', 'id'), 1, false)");
        $db->exec(file_get_contents(BASE_PATH . '/database/seed.sql'));
        $db->prepare('INSERT INTO migracoes (nome) VALUES (:nome)')->execute(['nome' => $migracao]);
        $db->commit();
    } catch (Throwable $erro) {
        $db->rollBack();
        throw $erro;
    }
    echo "Migração $migracao aplicada: avaliações apagadas e perguntas novas inseridas.\n";
}

if ((int) $db->query('SELECT COUNT(*) FROM perguntas')->fetchColumn() === 0) {
    $db->exec(file_get_contents(BASE_PATH . '/database/seed.sql'));
    echo "Perguntas padrão inseridas.\n";
}

/*
 * Migração única "remove-admin-padrao-2026-12": exclui a conta admin@apae.org.br
 * (o e-mail de exemplo do .env.example). Salvaguarda: só exclui se houver outra
 * conta ativa; senão, avisa e tenta de novo no próximo deploy, para a equipe não
 * ficar sem acesso nem a conta ser recriada logo abaixo pelo ADMIN_EMAIL.
 */
$migracao = 'remove-admin-padrao-2026-12';
$emailRemovido = 'admin@apae.org.br';
$aplicada = $db->prepare('SELECT 1 FROM migracoes WHERE nome = :nome');
$aplicada->execute(['nome' => $migracao]);
if (!$aplicada->fetchColumn()) {
    $outras = $db->prepare('SELECT COUNT(*) FROM usuarios WHERE ativo AND LOWER(email) <> LOWER(:email)');
    $outras->execute(['email' => $emailRemovido]);
    $existe = $db->prepare('SELECT COUNT(*) FROM usuarios WHERE LOWER(email) = LOWER(:email)');
    $existe->execute(['email' => $emailRemovido]);

    if ((int) $existe->fetchColumn() > 0 && (int) $outras->fetchColumn() === 0) {
        echo "Aviso: $emailRemovido não foi excluída porque é a única conta ativa. "
            . "Cadastre outro usuário em Usuários e faça um novo deploy.\n";
    } else {
        $db->beginTransaction();
        $excluir = $db->prepare('DELETE FROM usuarios WHERE LOWER(email) = LOWER(:email)');
        $excluir->execute(['email' => $emailRemovido]);
        $db->prepare('INSERT INTO migracoes (nome) VALUES (:nome)')->execute(['nome' => $migracao]);
        $db->commit();
        echo "Migração $migracao aplicada: {$excluir->rowCount()} conta(s) excluída(s).\n";
    }
}

$usuarios = new Usuario($db);
if ($usuarios->total() === 0) {
    $nome = env('ADMIN_NOME', 'Administrador');
    $email = env('ADMIN_EMAIL');
    $senha = env('ADMIN_SENHA');

    if (($email === null || $senha === null) && stream_isatty(STDIN)) {
        $email ??= trim((string) readline('E-mail do administrador: '));
        $senha ??= trim((string) readline('Senha (mín. 8 caracteres): '));
    }

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$senha || mb_strlen($senha) < 8) {
        echo "Aviso: Nenhum administrador criado. Defina ADMIN_EMAIL e ADMIN_SENHA (mín. 8 caracteres) e rode novamente.\n";
    } else {
        $usuarios->criar($nome, $email, $senha);
        echo "Administrador criado: $email\n";
    }
}

echo "Pronto.\n";
