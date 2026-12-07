<?php
/**
 * Diagnóstico de lentidão (somente administrador). Mede onde o tempo da página é gasto,
 * sem mostrar senhas nem dados.
 */
$t0 = $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true);
$tAntesAuth = microtime(true);
require_once __DIR__ . '/_auth.php';
$tAuth = microtime(true);
if (perfilAtual() !== 'admin') { http_response_code(403); exit('Somente administrador.'); }
session_write_close(); // não segura outras abas enquanto mede

$ms = fn(float $a, float $b) => number_format(($b - $a) * 1000, 0, ',', '.') . ' ms';
$linhas = [];
$linhas[] = ['Início do PHP até carregar o login (inclui esperar a sessão)', $ms($t0, $tAuth)];

$a = microtime(true); $ip = gethostbyname(DB_HOST); $b = microtime(true);
$linhas[] = ['Achar o endereço do banco (DNS)', $ms($a, $b) . ($ip === DB_HOST ? ' — FALHOU' : '')];

$a = microtime(true);
try {
    $novo = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME), DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $b = microtime(true);
    $linhas[] = ['Abrir conexão nova com o banco', $ms($a, $b)];
} catch (PDOException $e) { $linhas[] = ['Abrir conexão nova com o banco', 'ERRO']; $novo = null; }

$db = db();
$a = microtime(true); $db->query('SELECT 1')->fetchColumn(); $b = microtime(true);
$linhas[] = ['1 consulta simples (tempo de ida e volta)', $ms($a, $b)];
$a = microtime(true); for ($i = 0; $i < 20; $i++) $db->query('SELECT 1')->fetchColumn(); $b = microtime(true);
$linhas[] = ['20 consultas simples (uma página típica faz de 10 a 20)', $ms($a, $b)];
foreach (['centro_lancamentos' => 'Contar lançamentos do financeiro', 'producao_pecas' => 'Contar peças da produção'] as $tab => $rot) {
    $a = microtime(true);
    try { $n = (int)$db->query("SELECT COUNT(*) FROM $tab")->fetchColumn(); $b = microtime(true); $linhas[] = [$rot . " ($n)", $ms($a, $b)]; }
    catch (PDOException $e) { $linhas[] = [$rot, 'tabela não existe']; }
}
$a = microtime(true); $x = 0; for ($i = 0; $i < 2000000; $i++) $x += $i % 7; $b = microtime(true);
$linhas[] = ['Velocidade do processador (conta fixa)', $ms($a, $b)];
$linhas[] = ['Tempo total desta página', $ms($t0, microtime(true))];
$linhas[] = ['Versão do PHP', PHP_VERSION];
$linhas[] = ['OPcache (acelera o PHP)', function_exists('opcache_get_status') && @opcache_get_status(false) ? 'ligado' : 'desligado'];
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?><!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Diagnóstico</title>
<link rel="stylesheet" href="/css/admin.css?v=20261207b"></head>
<body style="overflow:auto;padding:24px"><div class="card" style="max-width:720px;margin:0 auto">
<h1 class="card-title">Diagnóstico de velocidade</h1>
<div class="table-wrap"><table><tbody>
<?php foreach ($linhas as [$k, $v]): ?><tr><td><?= e($k) ?></td><td style="text-align:right;white-space:nowrap"><strong><?= e($v) ?></strong></td></tr><?php endforeach ?>
</tbody></table></div>
<p class="text-muted" style="margin-top:14px">Atualize a página 2 ou 3 vezes e mande um print. <a href="/admin/index.php">Voltar ao painel</a></p>
</div></body></html>
