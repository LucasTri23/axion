<?php
/**
 * PCP — ações rápidas (JSON): toque na etapa, ações em lote e salvar pelo painel lateral.
 * Devolve o HTML das linhas alteradas e o resumo da OS para a tela se atualizar sem recarregar.
 */
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_producao_painel.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function prodJson(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') prodJson(['ok' => false, 'erro' => 'Método inválido.'], 405);
csrfVerify();
$db = db();
if (!prodReady($db)) prodJson(['ok' => false, 'erro' => 'Módulo de produção não ativado.'], 409);

$manager = podeGerenciarProducao();
$osId = (int)($_POST['os_id'] ?? 0);
$s = $db->prepare('SELECT id FROM producao_os WHERE id=?');
$s->execute([$osId]);
if (!$s->fetch()) prodJson(['ok' => false, 'erro' => 'OS não encontrada.'], 404);

$resumo = static function () use ($db, $osId): array {
    $r = prodResumoOs($db, $osId)[$osId] ?? ['pecas' => 0, 'expedidas' => 0, 'gramas' => 0, 'avanco' => 0, 'status' => array_fill_keys(array_keys(PROD_STATUS), 0)];
    return ['pecas' => $r['pecas'], 'expedidas' => $r['expedidas'], 'peso' => prodFmtPeso($r['gramas']),
        'avanco' => round($r['avanco'], 1), 'avanco_txt' => prodFmtPct($r['avanco']), 'status' => $r['status']];
};
$linha = static fn(int $id): string => prodLinhaHtml(prodPecaComResponsavel($db, $id), $manager);

$acao = $_POST['acao'] ?? '';
try {
    if ($acao === 'etapa') {
        $id = (int)($_POST['id'] ?? 0);
        $etapa = (string)($_POST['etapa'] ?? '');
        if (!in_array($etapa, PROD_FABRICACAO, true)) throw new InvalidArgumentException('Etapa inválida. A expedição muda pelo romaneio.');
        $valor = filter_var($_POST['valor'] ?? '', FILTER_VALIDATE_INT);
        prodGravarEtapas($db, $osId, $id, (int)($_POST['versao'] ?? -1), [$etapa => $valor], 'atualizar_peca');
        prodJson(['ok' => true, 'linhas' => [$id => $linha($id)], 'resumo' => $resumo()]);
    }

    if ($acao === 'lote') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        if (!$ids || count($ids) > 2000) throw new InvalidArgumentException('Selecione as peças.');
        $tipo = (string)($_POST['tipo'] ?? '');
        $db->beginTransaction();
        if ($tipo === 'etapa') {
            $etapa = (string)($_POST['etapa'] ?? '');
            if (!in_array($etapa, PROD_FABRICACAO, true)) throw new InvalidArgumentException('Escolha a etapa.');
            $valor = filter_var($_POST['valor'] ?? 100, FILTER_VALIDATE_INT);
            foreach ($ids as $id) prodGravarEtapas($db, $osId, $id, null, [$etapa => $valor], 'atualizar_peca', false);
            $descricao = PROD_ETAPAS[$etapa][0] . ' ' . $valor . '%';
        } elseif ($tipo === 'responsavel') {
            if (!$manager) throw new InvalidArgumentException('Só ADM e PCP atribuem responsáveis.');
            $resp = (int)($_POST['responsavel_id'] ?? 0);
            $nome = 'ninguém';
            if ($resp) {
                $u = $db->prepare('SELECT u.username FROM users u LEFT JOIN user_perfis p ON p.user_id=u.id WHERE u.id=? AND COALESCE(p.ativo,1)=1');
                $u->execute([$resp]);
                $nome = $u->fetchColumn();
                if (!$nome) throw new InvalidArgumentException('Responsável não encontrado ou inativo.');
            }
            $sel = $db->prepare('SELECT * FROM producao_pecas WHERE id=? AND os_id=? FOR UPDATE');
            $upd = $db->prepare('UPDATE producao_pecas SET responsavel_id=?, versao=versao+1 WHERE id=?');
            $get = $db->prepare('SELECT * FROM producao_pecas WHERE id=?');
            foreach ($ids as $id) {
                $sel->execute([$id, $osId]);
                $old = $sel->fetch();
                if (!$old) throw new InvalidArgumentException('Alguma peça selecionada não pertence a esta OS.');
                $upd->execute([$resp ?: null, $id]);
                $get->execute([$id]);
                prodAudit($db, 'atualizar_peca', $osId, $id, $old, $get->fetch(), false);
            }
            $descricao = 'Responsável: ' . $nome;
        } else {
            throw new InvalidArgumentException('Ação em lote inválida.');
        }
        prodAudit($db, 'lote', $osId, null, null, ['descricao' => $descricao, 'pecas' => count($ids), 'ids' => $ids]);
        $db->commit();
        $linhas = [];
        foreach ($ids as $id) $linhas[$id] = $linha($id);
        prodJson(['ok' => true, 'linhas' => $linhas, 'resumo' => $resumo(), 'mensagem' => $descricao . ' em ' . count($ids) . ' peça(s).']);
    }

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        $etapas = [];
        foreach (PROD_ETAPAS as $k => $_) $etapas[$k] = $_POST['etapas'][$k] ?? 0;
        if (!$manager) unset($etapas['exd']); // ajudante não mexe na expedição
        $db->beginTransaction();
        if ($manager) {
            $s = $db->prepare('SELECT * FROM producao_pecas WHERE id=? AND os_id=? FOR UPDATE');
            $s->execute([$id, $osId]);
            $old = $s->fetch();
            if (!$old) throw new InvalidArgumentException('Peça não encontrada nesta OS.');
            if ((int)$old['versao'] !== (int)($_POST['versao'] ?? -1)) throw new InvalidArgumentException('Esta peça foi atualizada por outra pessoa. Feche o painel e abra de novo.');
            $dados = prodPecaDados($db, $_POST);
            $e = prodEtapas(array_merge(prodEtapasDe($old), $etapas));
            if ($e['exd'] === 100) $e = array_fill_keys(array_keys(PROD_ETAPAS), 100);
            $db->prepare('UPDATE producao_pecas SET data=?,avulsas=?,descricao=?,tag=?,desenho=?,revisao=?,quantidade=?,peso_unitario=?,responsavel_id=?,romaneio=?,status=?,etapas=?,versao=versao+1 WHERE id=?')
                ->execute([...$dados, prodStatusDeEtapas($e), json_encode($e), $id]);
            $s = $db->prepare('SELECT * FROM producao_pecas WHERE id=?');
            $s->execute([$id]);
            prodAudit($db, 'atualizar_peca', $osId, $id, $old, $s->fetch());
        } else {
            prodGravarEtapas($db, $osId, $id, (int)($_POST['versao'] ?? -1), $etapas, 'atualizar_peca', true);
        }
        $db->commit();
        prodJson(['ok' => true, 'linhas' => [$id => $linha($id)], 'resumo' => $resumo(), 'mensagem' => 'Peça salva.']);
    }

    throw new InvalidArgumentException('Ação inválida.');
} catch (InvalidArgumentException $e) {
    if ($db->inTransaction()) $db->rollBack();
    $out = ['ok' => false, 'erro' => $e->getMessage()];
    // Em conflito de versão, devolve a linha atual para a tela se corrigir.
    if (in_array($acao, ['etapa', 'salvar'], true) && ($id = (int)($_POST['id'] ?? 0))) {
        $atual = prodPecaComResponsavel($db, $id);
        if ($atual && (int)$atual['os_id'] === $osId) $out['linhas'] = [$id => prodLinhaHtml($atual, $manager)];
    }
    prodJson($out, 422);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('[Axion produção ação] ' . $e->getMessage());
    prodJson(['ok' => false, 'erro' => 'Não foi possível salvar. Tente de novo.'], 500);
}
