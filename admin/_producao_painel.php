<?php
/**
 * PCP — apoio das telas: formatação, status pelas etapas, atualização rápida, romaneio e histórico legível.
 * As regras antigas (prodEstado, prodAvanco…) continuam em _producao_domain.php.
 */
require_once __DIR__ . '/_producao.php';

const PROD_ETAPAS_CURTAS = ['prep' => 'Prep', 'mont' => 'Mont', 'solda' => 'Solda', 'acab' => 'Acab', 'pint' => 'Pint', 'exd' => 'Exp'];
const PROD_FABRICACAO = ['prep', 'mont', 'solda', 'acab', 'pint'];
// Etapas que precisam estar em 100% para a peça entrar num romaneio (a pintura é opcional: há peças que saem sem pintar).
const PROD_PRE_ROMANEIO = ['prep', 'mont', 'solda', 'acab'];
const PROD_CAMPOS = ['data' => 'Data', 'avulsas' => 'Avulsas', 'descricao' => 'Descrição', 'tag' => 'TAG', 'desenho' => 'Desenho',
    'revisao' => 'Revisão', 'quantidade' => 'Quantidade', 'peso_unitario' => 'Peso unitário', 'responsavel_id' => 'Responsável', 'romaneio' => 'Romaneio'];

function prodFmtData(?string $d): string {
    return $d ? date('d/m/Y', strtotime($d)) : '—';
}

function prodFmtDataHora(?string $d): string {
    return $d ? date('d/m/Y H:i', strtotime($d)) : '—';
}

/** Peso legível: toneladas acima de 1.000 kg, senão kg. */
function prodFmtPeso($gramas): string {
    $kg = (float)$gramas / 1000;
    if ($kg >= 1000) return number_format($kg / 1000, 2, ',', '.') . ' t';
    return number_format($kg, $kg < 10 ? 2 : 1, ',', '.') . ' kg';
}

function prodFmtPct(float $v): string {
    return number_format($v, $v > 0 && $v < 10 ? 1 : 0, ',', '.') . '%';
}

/** O status vem das etapas: não há dois controles para a mesma informação. */
function prodStatusDeEtapas(array $e): string {
    if (($e['exd'] ?? 0) >= 100) return 'expedido';
    if (($e['exd'] ?? 0) > 0) return 'romaneio';
    if (($e['pint'] ?? 0) > 0) return 'pintura';
    return array_sum(array_map('intval', $e)) > 0 ? 'preparacao' : 'pendente';
}

function prodFabricada(array $e): bool {
    foreach (PROD_PRE_ROMANEIO as $k) if ((int)($e[$k] ?? 0) < 100) return false;
    return true;
}

function prodEtapasDe(array $peca): array {
    $e = json_decode((string)$peca['etapas'], true);
    return is_array($e) ? array_merge(array_fill_keys(array_keys(PROD_ETAPAS), 0), array_map('intval', $e)) : array_fill_keys(array_keys(PROD_ETAPAS), 0);
}

function prodGramas(array $peca): int {
    return prodPesoGramas((string)$peca['peso_unitario']) * (int)$peca['quantidade'];
}

/** [classe, texto] do prazo de uma OS. */
function prodPrazo(?string $prazo, bool $concluida): array {
    if ($concluida) return ['ok', 'Concluída'];
    if (!$prazo) return ['none', 'Sem prazo'];
    $hoje = new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo'));
    $dias = (int)$hoje->diff(new DateTimeImmutable($prazo, new DateTimeZone('America/Sao_Paulo')))->format('%r%a');
    if ($dias < 0) return ['late', 'Atrasada ' . abs($dias) . ($dias === -1 ? ' dia' : ' dias')];
    if ($dias === 0) return ['soon', 'Entrega hoje'];
    if ($dias <= 7) return ['soon', 'Faltam ' . $dias . ($dias === 1 ? ' dia' : ' dias')];
    return ['ok', 'Faltam ' . $dias . ' dias'];
}

/** Números de cada OS: peças, expedidas, peso, avanço ponderado por peso (ou por peça, se não houver peso) e contagem por status. */
function prodResumoOs(PDO $db, ?int $osId = null): array {
    $sql = 'SELECT os_id, quantidade, peso_unitario, etapas, status FROM producao_pecas' . ($osId ? ' WHERE os_id=?' : '');
    $s = $db->prepare($sql);
    $s->execute($osId ? [$osId] : []);
    $out = [];
    foreach ($s->fetchAll() as $p) {
        $o = &$out[(int)$p['os_id']];
        $o ??= ['pecas' => 0, 'expedidas' => 0, 'gramas' => 0, 'gramas_exp' => 0, 'ponderado' => 0.0, 'soma_avanco' => 0.0,
            'status' => array_fill_keys(array_keys(PROD_STATUS), 0)];
        $e = prodEtapasDe($p);
        $g = prodGramas($p);
        $av = prodAvanco($e);
        $st = prodStatusDeEtapas($e);
        $o['pecas']++;
        $o['gramas'] += $g;
        $o['ponderado'] += $g * $av;
        $o['soma_avanco'] += $av;
        $o['status'][$st]++;
        if ($st === 'expedido') { $o['expedidas']++; $o['gramas_exp'] += $g; }
        unset($o);
    }
    foreach ($out as &$o) {
        $o['avanco'] = $o['gramas'] > 0 ? $o['ponderado'] / $o['gramas'] : ($o['pecas'] ? $o['soma_avanco'] / $o['pecas'] : 0);
        $o['concluida'] = $o['pecas'] > 0 && $o['expedidas'] === $o['pecas'];
    }
    unset($o);
    return $out;
}

function prodPessoas(PDO $db): array {
    return $db->query('SELECT u.id,u.username FROM users u LEFT JOIN user_perfis p ON p.user_id=u.id WHERE COALESCE(p.ativo,1)=1 ORDER BY u.username')->fetchAll();
}

/**
 * Grava novas etapas de uma peça (status calculado), com trava de versão e auditoria.
 * $versao null = sem conferência de versão (ações em lote e romaneio, que já travam a linha).
 */
function prodGravarEtapas(PDO $db, int $osId, int $pecaId, ?int $versao, array $novas, string $acao, ?bool $notify = null): array {
    $proprio = !$db->inTransaction();
    if ($proprio) $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT * FROM producao_pecas WHERE id=? AND os_id=? FOR UPDATE');
        $s->execute([$pecaId, $osId]);
        $old = $s->fetch();
        if (!$old) throw new InvalidArgumentException('Peça não encontrada nesta OS.');
        if ($versao !== null && (int)$old['versao'] !== $versao) {
            throw new InvalidArgumentException('Esta peça foi atualizada por outra pessoa. A linha foi recarregada; confira e tente de novo.');
        }
        $e = prodEtapas(array_merge(prodEtapasDe($old), $novas));
        if ($e['exd'] === 100) $e = array_fill_keys(array_keys(PROD_ETAPAS), 100);
        $status = prodStatusDeEtapas($e);
        if ($e === prodEtapasDe($old) && $status === $old['status']) {
            if ($proprio) $db->commit();
            return $old;
        }
        $db->prepare('UPDATE producao_pecas SET status=?, etapas=?, versao=versao+1 WHERE id=?')->execute([$status, json_encode($e), $pecaId]);
        $s = $db->prepare('SELECT * FROM producao_pecas WHERE id=?');
        $s->execute([$pecaId]);
        $new = $s->fetch();
        if ($notify === null) {
            // Vários toques seguidos da mesma pessoa na mesma peça geram um aviso só.
            $u = $db->prepare('SELECT MAX(created_at) FROM producao_auditoria WHERE peca_id=? AND user_id=?');
            $u->execute([$pecaId, $_SESSION['user_id']]);
            $ultimo = $u->fetchColumn();
            $agora = $db->query('SELECT NOW()')->fetchColumn();
            $notify = !$ultimo || strtotime((string)$agora) - strtotime((string)$ultimo) > 120;
        }
        prodAudit($db, $acao, $osId, $pecaId, $old, $new, $notify);
        if ($proprio) $db->commit();
        return $new;
    } catch (Throwable $e) {
        if ($proprio && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function prodPecaComResponsavel(PDO $db, int $pecaId): array {
    $s = $db->prepare('SELECT p.*, u.username AS responsavel FROM producao_pecas p LEFT JOIN users u ON u.id=p.responsavel_id WHERE p.id=?');
    $s->execute([$pecaId]);
    return $s->fetch() ?: [];
}

// ── Romaneio ─────────────────────────────────────────────────────────

function prodGarantirRomaneios(PDO $db): void {
    static $ok = false;
    if ($ok) return;
    try {
        $db->query('SELECT romaneio_id FROM producao_romaneio_pecas LIMIT 0');
    } catch (PDOException $e) {
        $schema = require __DIR__ . '/_producao_schema.php';
        $db->exec($schema['producao_romaneios']);
        $db->exec($schema['producao_romaneio_pecas']);
    }
    $ok = true;
}

function prodProximoRomaneio(PDO $db): string {
    $max = 0;
    foreach ($db->query('SELECT numero FROM producao_romaneios')->fetchAll(PDO::FETCH_COLUMN) as $n) {
        if (preg_match('/(\d+)$/', (string)$n, $m)) $max = max($max, (int)$m[1]);
    }
    return 'RM-' . str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
}

/** Cria o romaneio com as peças fabricadas. Elas ficam "em romaneio" (expedição 50%) até a confirmação. */
function prodCriarRomaneio(PDO $db, int $osId, array $ids, array $dados): int {
    prodGarantirRomaneios($db);
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) throw new InvalidArgumentException('Selecione as peças do romaneio.');
    $db->beginTransaction();
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $s = $db->prepare("SELECT * FROM producao_pecas WHERE os_id=? AND id IN ($in) FOR UPDATE");
        $s->execute([$osId, ...$ids]);
        $pecas = $s->fetchAll();
        if (count($pecas) !== count($ids)) throw new InvalidArgumentException('Alguma peça selecionada não pertence a esta OS.');
        $s = $db->prepare("SELECT rp.peca_id, r.numero FROM producao_romaneio_pecas rp JOIN producao_romaneios r ON r.id=rp.romaneio_id
            WHERE r.situacao <> 'cancelado' AND rp.peca_id IN ($in)");
        $s->execute($ids);
        if ($ja = $s->fetchAll()) {
            throw new InvalidArgumentException('Peça já está no romaneio ' . $ja[0]['numero'] . '. Tire-a de lá antes (cancelando o romaneio).');
        }
        $faltam = array_filter($pecas, fn($p) => !prodFabricada(prodEtapasDe($p)));
        if ($faltam) {
            $tags = array_map(fn($p) => $p['tag'] ?: '#' . $p['id'], array_slice($faltam, 0, 5));
            throw new InvalidArgumentException('Só entram no romaneio peças com preparação, montagem, solda e acabamento concluídos (a pintura é opcional). Faltam: ' . implode(', ', $tags) . (count($faltam) > 5 ? '…' : '') . '.');
        }
        $numero = prodProximoRomaneio($db);
        $data = prodData((string)($dados['data'] ?? ''), false) ?? date('Y-m-d');
        $db->prepare('INSERT INTO producao_romaneios (os_id, numero, data, transportador, placa, observacao, created_by) VALUES (?,?,?,?,?,?,?)')
            ->execute([$osId, $numero, $data, prodTexto($dados, 'transportador', 150), prodTexto($dados, 'placa', 20), prodTexto($dados, 'observacao', 255), $_SESSION['user_id']]);
        $rid = (int)$db->lastInsertId();
        $link = $db->prepare('INSERT INTO producao_romaneio_pecas (romaneio_id, peca_id) VALUES (?,?)');
        $rom = $db->prepare('UPDATE producao_pecas SET romaneio=? WHERE id=?');
        foreach ($pecas as $p) {
            $link->execute([$rid, $p['id']]);
            $rom->execute([$numero, $p['id']]);
            prodGravarEtapas($db, $osId, (int)$p['id'], null, ['exd' => 50], 'romaneio_peca', false);
        }
        prodAudit($db, 'romaneio_criar', $osId, null, null, ['numero' => $numero, 'pecas' => count($pecas)]);
        $db->commit();
        return $rid;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function prodRomaneio(PDO $db, int $id): ?array {
    prodGarantirRomaneios($db);
    $s = $db->prepare('SELECT r.*, o.numero AS os_numero, o.cliente, o.titulo, u.username AS criado_por FROM producao_romaneios r
        JOIN producao_os o ON o.id=r.os_id LEFT JOIN users u ON u.id=r.created_by WHERE r.id=?');
    $s->execute([$id]);
    $r = $s->fetch();
    if (!$r) return null;
    $s = $db->prepare('SELECT p.* FROM producao_romaneio_pecas rp JOIN producao_pecas p ON p.id=rp.peca_id WHERE rp.romaneio_id=? ORDER BY p.tag, p.id');
    $s->execute([$id]);
    $r['pecas'] = $s->fetchAll();
    return $r;
}

/** Confirma a saída: peças expedidas (100%). */
function prodConfirmarRomaneio(PDO $db, int $id): void {
    $r = prodRomaneio($db, $id);
    if (!$r || $r['situacao'] !== 'aberto') throw new InvalidArgumentException('Romaneio não está aberto.');
    $db->beginTransaction();
    try {
        foreach ($r['pecas'] as $p) prodGravarEtapas($db, (int)$r['os_id'], (int)$p['id'], null, ['exd' => 100], 'romaneio_peca', false);
        $db->prepare("UPDATE producao_romaneios SET situacao='expedido', confirmado_em=NOW() WHERE id=?")->execute([$id]);
        prodAudit($db, 'romaneio_confirmar', (int)$r['os_id'], null, null, ['numero' => $r['numero'], 'pecas' => count($r['pecas'])]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** Cancela um romaneio aberto: as peças voltam a "fabricadas" (expedição 0%). */
function prodCancelarRomaneio(PDO $db, int $id): void {
    $r = prodRomaneio($db, $id);
    if (!$r || $r['situacao'] !== 'aberto') throw new InvalidArgumentException('Só romaneios abertos podem ser cancelados.');
    $db->beginTransaction();
    try {
        $rom = $db->prepare("UPDATE producao_pecas SET romaneio='' WHERE id=? AND romaneio=?");
        foreach ($r['pecas'] as $p) {
            prodGravarEtapas($db, (int)$r['os_id'], (int)$p['id'], null, ['exd' => 0], 'romaneio_peca', false);
            $rom->execute([$p['id'], $r['numero']]);
        }
        $db->prepare("UPDATE producao_romaneios SET situacao='cancelado' WHERE id=?")->execute([$id]);
        prodAudit($db, 'romaneio_cancelar', (int)$r['os_id'], null, null, ['numero' => $r['numero']]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

// ── Histórico legível ───────────────────────────────────────────────

/** Frases do que mudou num evento da auditoria. $nomes = [user_id => login]. */
function prodHistoricoFrases(array $h, array $nomes = []): array {
    $antes = json_decode((string)$h['antes'], true) ?: [];
    $depois = json_decode((string)$h['depois'], true) ?: [];
    switch ($h['acao']) {
        case 'abrir_os': return ['Abriu a OS ' . ($depois['numero'] ?? '') . ' — ' . ($depois['cliente'] ?? '')];
        case 'editar_os': return ['Editou os dados da OS'];
        case 'adicionar_peca': return ['Cadastrou a peça ' . (($depois['dados'][3] ?? '') ?: ($depois['dados'][2] ?? ''))];
        case 'importar_planilha': return ['Importou a lista ' . ($depois['arquivo'] ?? '') . ' (' . (int)($depois['itens'] ?? 0) . ' peças)'];
        case 'importar_peca': return ['Peça importada da lista'];
        case 'anexar_documento': return ['Anexou o documento ' . ($depois['nome'] ?? '')];
        case 'romaneio_criar': return ['Gerou o romaneio ' . ($depois['numero'] ?? '') . ' com ' . (int)($depois['pecas'] ?? 0) . ' peças'];
        case 'romaneio_confirmar': return ['Confirmou a expedição do romaneio ' . ($depois['numero'] ?? '')];
        case 'romaneio_cancelar': return ['Cancelou o romaneio ' . ($depois['numero'] ?? '')];
        case 'lote': return [($depois['descricao'] ?? 'Ação em lote') . ' em ' . (int)($depois['pecas'] ?? 0) . ' peças'];
    }
    if (!$antes || !$depois) return [ucfirst(str_replace('_', ' ', (string)$h['acao']))];
    $frases = [];
    $ea = is_array($antes['etapas'] ?? null) ? $antes['etapas'] : (json_decode((string)($antes['etapas'] ?? ''), true) ?: []);
    $ed = is_array($depois['etapas'] ?? null) ? $depois['etapas'] : (json_decode((string)($depois['etapas'] ?? ''), true) ?: []);
    foreach (PROD_ETAPAS as $k => [$label]) {
        if ((int)($ea[$k] ?? 0) !== (int)($ed[$k] ?? 0)) $frases[] = $label . ' ' . (int)($ea[$k] ?? 0) . '% → ' . (int)($ed[$k] ?? 0) . '%';
    }
    if (($antes['status'] ?? '') !== ($depois['status'] ?? '') && !$frases) {
        $frases[] = 'Status ' . (PROD_STATUS[$antes['status'] ?? ''] ?? '—') . ' → ' . (PROD_STATUS[$depois['status'] ?? ''] ?? '—');
    }
    foreach (PROD_CAMPOS as $k => $label) {
        $a = (string)($antes[$k] ?? ''); $d = (string)($depois[$k] ?? '');
        if ($k === 'peso_unitario' || $k === 'quantidade') { if ((float)$a === (float)$d) continue; }
        elseif ($a === $d) continue;
        if ($k === 'responsavel_id') { $a = $nomes[(int)$a] ?? ($a ? '#' . $a : 'ninguém'); $d = $nomes[(int)$d] ?? ($d ? '#' . $d : 'ninguém'); }
        if ($k === 'data') { $a = prodFmtData($a ?: null); $d = prodFmtData($d ?: null); }
        $frases[] = $label . ': ' . ($a === '' ? '—' : $a) . ' → ' . ($d === '' ? '—' : $d);
    }
    return $frases ?: ['Salvou sem alterações'];
}

function prodHistoricoPeca(array $h): string {
    $depois = json_decode((string)$h['depois'], true) ?: [];
    $antes = json_decode((string)$h['antes'], true) ?: [];
    $tag = $depois['tag'] ?? $antes['tag'] ?? '';
    return $h['peca_id'] ? ($tag !== '' ? $tag : 'Peça #' . (int)$h['peca_id']) : '';
}

// ── Linha da lista de peças ─────────────────────────────────────────

/** HTML de uma linha (usado na página e nas respostas rápidas, para trocar só a linha alterada). */
function prodLinhaHtml(array $p, bool $manager): string {
    $e = prodEtapasDe($p);
    $st = prodStatusDeEtapas($e);
    $g = prodGramas($p);
    $av = prodAvanco($e);
    $busca = mb_strtolower(implode(' ', [$p['tag'], $p['descricao'], $p['desenho'], $p['romaneio'], $p['avulsas'], $p['responsavel'] ?? '']), 'UTF-8');
    $dados = ['id' => (int)$p['id'], 'versao' => (int)$p['versao'], 'data' => $p['data'], 'avulsas' => $p['avulsas'], 'descricao' => $p['descricao'],
        'tag' => $p['tag'], 'desenho' => $p['desenho'], 'revisao' => $p['revisao'], 'quantidade' => (int)$p['quantidade'],
        'peso_unitario' => (string)(float)$p['peso_unitario'], 'responsavel_id' => (int)$p['responsavel_id'], 'responsavel' => $p['responsavel'] ?? '',
        'romaneio' => $p['romaneio'], 'etapas' => $e, 'status' => $st];
    ob_start(); ?>
<tr data-peca-id="<?= (int)$p['id'] ?>" data-status="<?= e($st) ?>" data-resp="<?= (int)$p['responsavel_id'] ?>" data-grams="<?= $g ?>" data-busca="<?= e($busca) ?>" data-fab="<?= prodFabricada($e) ? 1 : 0 ?>" data-peca="<?= e(json_encode($dados, JSON_UNESCAPED_UNICODE)) ?>">
  <td class="pc-sel"><input type="checkbox" data-sel aria-label="<?= e('Selecionar ' . ($p['tag'] ?: $p['descricao'])) ?>"></td>
  <td class="pc-id">
    <button type="button" class="pc-open" data-abrir><strong><?= e($p['tag'] ?: 'Peça #' . $p['id']) ?></strong><span><?= e($p['descricao']) ?></span></button>
    <small><?= e(implode(' · ', array_filter([$p['desenho'] ? 'Des. ' . $p['desenho'] . ($p['revisao'] ? ' ' . $p['revisao'] : '') : '', $p['romaneio'] ? $p['romaneio'] : '', $p['avulsas'] ? 'Avulsas ' . $p['avulsas'] : '']))) ?></small>
  </td>
  <td class="pc-num"><?= (int)$p['quantidade'] ?></td>
  <td class="pc-peso"><strong><?= e(prodFmtPeso($g)) ?></strong><small><?= e(number_format((float)$p['peso_unitario'], 2, ',', '.')) ?> kg/pç</small></td>
  <td class="pc-resp"><?= e($p['responsavel'] ?? '' ?: '—') ?></td>
  <td class="pc-etapas">
    <div class="stg-row" role="group" aria-label="Etapas">
      <?php foreach (PROD_ETAPAS_CURTAS as $k => $curta): $v = (int)$e[$k]; ?>
        <button type="button" class="stg<?= $v === 100 ? ' is-done' : ($v > 0 ? ' is-part' : '') ?>" style="--p:<?= $v ?>" data-etapa="<?= $k ?>" data-valor="<?= $v ?>"
          <?= $k === 'exd' ? 'disabled' : '' ?> title="<?= e(PROD_ETAPAS[$k][0] . ' ' . $v . '%' . ($k === 'exd' ? ' — muda pelo romaneio' : ' — toque para avançar 25%')) ?>">
          <span class="stg-ring"></span><span class="stg-lbl"><?= $curta ?></span>
        </button>
      <?php endforeach ?>
    </div>
  </td>
  <td class="pc-st"><span class="prod-stage prod-stage-<?= e($st) ?>"><?= e(PROD_STATUS[$st]) ?></span><div class="pc-bar"><i style="width:<?= round($av, 1) ?>%"></i></div><small><?= e(prodFmtPct($av)) ?></small></td>
</tr>
<?php
    return (string)ob_get_clean();
}
