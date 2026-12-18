<?php
/**
 * Gerador de Propostas — Padrão Comercial (pequena) e Personalizada
 * (o padrão Técnica/grande não é mais criado, só editado/impresso)
 * OWASP A01/A03/A04: auth + prepared statements + CSRF + validação
 */
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_layout.php';

$db = db();

// ── Padrões de conteúdo (texto base editável por proposta) ────────
function defaultsGrande(): array {
    return [
        'apresentacao' => "A AXION INDUSTRIAL LTDA apresenta a presente Proposta Técnica-Comercial, visando à fabricação de estruturas metálicas, montagem de chapas de desgaste, fabricação de estruturas leves, médias e pesadas, bem como serviços correlatos de preparação de superfície, pintura industrial e montagem final.\nA proposta foi elaborada considerando os padrões industriais, requisitos técnicos e operacionais do cliente, prezando pela qualidade, rastreabilidade, conformidade técnica e cumprimento de prazos acordados entre as partes.",
        'objetivo' => 'O objetivo desta proposta é estabelecer as condições técnicas e comerciais para a fabricação e montagem de estruturas metálicas, garantindo qualidade dimensional, acabamento adequado, proteção anticorrosiva e atendimento às necessidades produtivas do cliente.',
        'end_entrega_rua'    => 'Rua Isamar Raul Mendes, nº 30',
        'end_entrega_bairro' => 'São Paulo',
        'end_entrega_cidade' => 'Matozinhos – MG',
        'end_entrega_cep'    => '35720-000',
        'end_fat_rua'    => 'Rua Gercino Pereira da Costa, nº 156',
        'end_fat_bairro' => 'Maracanã',
        'end_fat_cidade' => 'Prudente de Morais – MG',
        'end_fat_cep'    => '35738-000',
        'escopo' => [
            ['titulo' => 'Montagem de Chapas de Desgaste', 'valor' => 'R$ 3,00 (três reais) por quilo',
             'corpo' => "As chapas de desgaste serão enviadas à AXION já cortadas e escamadas\nApós recebimento, as chapas passarão por jateamento abrasivo, aplicação de tinta de fundo com espessura mínima de 60 microns e montagem nos equipamentos designados pelo cliente"],
            ['titulo' => 'Fabricação de Estruturas Metálicas – Médio e Pesado Porte', 'valor' => 'R$ 8,50 (oito reais e cinquenta centavos) por quilo, mediante ticket de balança',
             'corpo' => "Fabricação conforme desenhos, projetos e especificações fornecidas pelo cliente\nAplicável a estruturas de médio e grande porte, guarda-corpos, proteções coletivas e similares"],
            ['titulo' => 'Tratamento de Superfície e Pintura', 'valor' => 'Incluso conforme escopo acordado',
             'corpo' => "Pré-montagem em 2 estágios: montagem inicial e montagem definitiva após a 1ª demão de tinta\nAplicação da 2ª demão de tinta após a montagem final\nEspessura total do sistema de pintura: 200 micras"],
        ],
        'armazenamento' => 'Após pintura e inspeção, as estruturas permanecerão em área coberta. Posteriormente, serão embaladas com madeira e cintadas, garantindo integridade e qualidade até o destino final.',
        'area_pintura' => '1.200 m²',
        'area_externa' => '5.500 m²',
        'prazo_execucao' => 'O prazo de entrega será sempre alinhado previamente com o PCP e a área responsável, em função da necessidade produtiva do cliente.',
        'data_inicio' => '',
        'condicao_pagamento' => "Medição realizada no dia 15, com pagamento no dia 20\nMedição realizada no dia 30, com pagamento no dia 04 do mês subsequente\nO pagamento será efetuado via depósito em conta",
        'material' => 'axion',
        'material_obs' => '',
        'exclusoes' => "Fornecimento de projetos, desenhos ou memoriais de cálculo não fornecidos pelo cliente\nFornecimento de matérias-primas ou insumos não especificados no escopo\nTransporte das estruturas até o destino final, salvo contratação específica\nMontagens em campo, salvo quando expressamente acordadas\nServiços não descritos explicitamente nesta proposta",
        'resp_contratada' => "Executar os serviços conforme especificações técnicas, normas aplicáveis e orientações do cliente\nGarantir qualidade de fabricação, soldagem, pintura e acabamento\nDisponibilizar mão de obra qualificada, equipamentos e infraestrutura fabril\nRealizar inspeções e controles internos antes da liberação das peças\nZelar pela integridade dos materiais enquanto sob sua responsabilidade",
        'resp_contratante' => "Fornecer projetos, desenhos e especificações técnicas necessárias\nValidar medições e autorizar faturamentos\nDefinir prioridades e prazos junto ao PCP\nEfetuar os pagamentos conforme condições acordadas",
        'comentarios' => 'A AXION INDUSTRIAL LTDA reafirma seu compromisso com qualidade, confiabilidade, cumprimento de prazos e parceria industrial, colocando-se à disposição para quaisquer esclarecimentos adicionais ou ajustes necessários.',
        'observacoes' => '',
        'resp_nome'  => 'Rômulo Anjos',
        'resp_cargo' => 'Gerente Comercial',
        'resp_tel'   => '(31) 97157-1412 | (31) 97191-9658 | (31) 97159-4583',
        'cidade_assinatura' => 'Matozinhos',
    ];
}

function defaultsPequena(): array {
    // Começa em branco: apenas dados fiscais e frete vêm preenchidos.
    return [
        'apresentacao' => '',
        'itens' => [
            ['descricao' => '', 'desenho' => '', 'posicao' => ''],
        ],
        'valores' => [
            ['descricao' => '', 'quantidade' => '', 'valor' => '', 'observacao' => ''],
        ],
        'fornecimento' => '',
        'valor_total' => '',
        'obs_fiscal'  => 'Os impostos incidentes deverão ser destacados conforme emissão da nota fiscal e enquadramento fiscal aplicável.',
        'regime_tributario' => 'Lucro Presumido',
        'icms' => '18%',
        'pis' => '0,65%', 'cofins' => '3%', 'iss' => '3%', 'inss' => '11%',
        'condicao_pagamento' => '',
        'prazo_entrega' => '',
        'frete' => 'FOB – retirada nas instalações da AXION INDUSTRIAL',
        'validade' => '',
        'material' => 'axion',
        'material_obs' => '',
        'resp_contratada' => '',
        'resp_contratante' => '',
        'exclusoes' => '',
        'observacoes' => '',
    ];
}

function defaultsPersonalizada(): array {
    return [
        'titulo_documento' => 'PROPOSTA COMERCIAL',
        'assinatura_padrao' => '1',
        'secoes' => [
            ['titulo' => '', 'formato' => 'texto', 'conteudo' => ''],
        ],
    ];
}

/** Garante que a coluna `tipo` aceite 'personalizada' (bancos criados antes). */
function ensureTipoPersonalizada(PDO $db): void {
    try {
        $col = $db->query("SHOW COLUMNS FROM propostas LIKE 'tipo'")->fetch();
        if ($col && stripos((string)$col['Type'], 'personalizada') === false) {
            $db->exec("ALTER TABLE propostas MODIFY tipo ENUM('grande','pequena','personalizada') NOT NULL");
        }
    } catch (PDOException $e) { /* banco sem SHOW COLUMNS (ex.: testes) */ }
}

function loadProposta(int $id): ?array {
    $stmt = db()->prepare('SELECT * FROM propostas WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) return null;
    $row['dados'] = json_decode($row['dados'] ?: '[]', true) ?: [];
    return $row;
}

// ── Processar POST ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) $db->prepare('DELETE FROM propostas WHERE id = ?')->execute([$id]);
        redirect('/admin/propostas.php?deleted=1');
    }

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $tipo = in_array($_POST['tipo'] ?? '', ['grande', 'pequena', 'personalizada'], true) ? $_POST['tipo'] : 'pequena';

        $numero   = substr(trim($_POST['numero'] ?? ''), 0, 50);
        $revisao  = substr(trim($_POST['revisao'] ?? '00'), 0, 10);
        $dataProp = trim($_POST['data_proposta'] ?? '');
        $dataProp = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataProp) ? $dataProp : null;

        $clienteNome    = substr(trim(strip_tags($_POST['cliente_nome'] ?? '')), 0, 255);
        $clienteContato = substr(trim(strip_tags($_POST['cliente_contato'] ?? '')), 0, 255);
        $clienteCnpj    = substr(trim(strip_tags($_POST['cliente_cnpj'] ?? '')), 0, 30);
        $objeto         = substr(trim(strip_tags($_POST['objeto'] ?? '')), 0, 255);

        if ($clienteNome === '') {
            redirect('/admin/propostas.php?' . ($id ? "id=$id" : "novo=$tipo") . '&erro=cliente');
        }

        // Campos comuns
        $dados = [
            'apresentacao'       => trim($_POST['apresentacao'] ?? ''),
            'condicao_pagamento' => trim($_POST['condicao_pagamento'] ?? ''),
            'material'           => in_array($_POST['material'] ?? '', ['axion','cliente','outro'], true) ? $_POST['material'] : 'axion',
            'material_obs'       => trim($_POST['material_obs'] ?? ''),
            'exclusoes'          => trim($_POST['exclusoes'] ?? ''),
            'resp_contratada'    => trim($_POST['resp_contratada'] ?? ''),
            'resp_contratante'   => trim($_POST['resp_contratante'] ?? ''),
            'observacoes'        => trim($_POST['observacoes'] ?? ''),
            'obs_escopo'         => trim($_POST['obs_escopo'] ?? ''),
        ];

        if ($tipo === 'personalizada') {
            $secTitulos  = $_POST['secao_titulo']   ?? [];
            $secFormatos = $_POST['secao_formato']  ?? [];
            $secConteuds = $_POST['secao_conteudo'] ?? [];
            $secoes = [];
            foreach ($secTitulos as $i => $t) {
                $t = trim(strip_tags((string)$t));
                $c = trim((string)($secConteuds[$i] ?? ''));
                if ($t === '' && $c === '') continue;
                $f = $secFormatos[$i] ?? 'texto';
                $secoes[] = [
                    'titulo'   => substr($t, 0, 255),
                    'formato'  => in_array($f, ['texto', 'lista'], true) ? $f : 'texto',
                    'conteudo' => $c,
                ];
            }
            $dados = [
                'titulo_documento' => substr(trim(strip_tags($_POST['titulo_documento'] ?? '')), 0, 120),
                'secoes'           => $secoes,
                'assinatura_padrao' => !empty($_POST['assinatura_padrao']) ? '1' : '0',
            ];
            ensureTipoPersonalizada($db);
        } elseif ($tipo === 'grande') {
            $titulos = $_POST['escopo_titulo'] ?? [];
            $valores = $_POST['escopo_valor']  ?? [];
            $corpos  = $_POST['escopo_corpo']  ?? [];
            $escopo  = [];
            foreach ($titulos as $i => $t) {
                $t = trim($t);
                if ($t === '') continue;
                $escopo[] = [
                    'titulo' => substr($t, 0, 255),
                    'valor'  => substr(trim($valores[$i] ?? ''), 0, 255),
                    'corpo'  => trim($corpos[$i] ?? ''),
                ];
            }
            $dados += [
                'objetivo'           => trim($_POST['objetivo'] ?? ''),
                'end_entrega_rua'    => substr(trim($_POST['end_entrega_rua'] ?? ''), 0, 255),
                'end_entrega_bairro' => substr(trim($_POST['end_entrega_bairro'] ?? ''), 0, 120),
                'end_entrega_cidade' => substr(trim($_POST['end_entrega_cidade'] ?? ''), 0, 120),
                'end_entrega_cep'    => substr(trim($_POST['end_entrega_cep'] ?? ''), 0, 20),
                'end_fat_rua'        => substr(trim($_POST['end_fat_rua'] ?? ''), 0, 255),
                'end_fat_bairro'     => substr(trim($_POST['end_fat_bairro'] ?? ''), 0, 120),
                'end_fat_cidade'     => substr(trim($_POST['end_fat_cidade'] ?? ''), 0, 120),
                'end_fat_cep'        => substr(trim($_POST['end_fat_cep'] ?? ''), 0, 20),
                'escopo'             => $escopo,
                'armazenamento'      => trim($_POST['armazenamento'] ?? ''),
                'area_pintura'       => substr(trim($_POST['area_pintura'] ?? ''), 0, 40),
                'area_externa'       => substr(trim($_POST['area_externa'] ?? ''), 0, 40),
                'prazo_execucao'     => trim($_POST['prazo_execucao'] ?? ''),
                'data_inicio'        => substr(trim($_POST['data_inicio'] ?? ''), 0, 40),
                'comentarios'        => trim($_POST['comentarios'] ?? ''),
                'resp_nome'          => substr(trim($_POST['resp_nome'] ?? ''), 0, 120),
                'resp_cargo'         => substr(trim($_POST['resp_cargo'] ?? ''), 0, 120),
                'resp_tel'           => substr(trim($_POST['resp_tel'] ?? ''), 0, 120),
                'cidade_assinatura'  => substr(trim($_POST['cidade_assinatura'] ?? ''), 0, 80),
            ];
        } else {
            $descs = $_POST['item_desc']  ?? [];
            $desen = $_POST['item_desenho'] ?? [];
            $pos   = $_POST['item_pos']   ?? [];
            $itens = [];
            foreach ($descs as $i => $d) {
                $d = trim($d);
                if ($d === '') continue;
                $itens[] = [
                    'descricao' => substr($d, 0, 255),
                    'desenho'   => substr(trim($desen[$i] ?? ''), 0, 255),
                    'posicao'   => substr(trim($pos[$i] ?? ''), 0, 20),
                ];
            }
            $valorDescs = $_POST['valor_descricao'] ?? [];
            $valorNums  = $_POST['valor_item'] ?? [];
            $valorQuantidades = $_POST['valor_quantidade'] ?? [];
            $valorObservacoes = $_POST['valor_observacao'] ?? [];
            $valores = [];
            foreach ($valorDescs as $i => $descricaoValor) {
                $descricaoValor = trim(strip_tags($descricaoValor));
                $valorItem = trim(strip_tags($valorNums[$i] ?? ''));
                $quantidade = trim(strip_tags($valorQuantidades[$i] ?? ''));
                $observacao = trim(strip_tags($valorObservacoes[$i] ?? ''));
                if ($descricaoValor === '' && $valorItem === '' && $quantidade === '' && $observacao === '') continue;
                $valores[] = [
                    'descricao' => substr($descricaoValor, 0, 255),
                    'valor' => substr($valorItem, 0, 40),
                    'quantidade' => substr($quantidade, 0, 80),
                    'observacao' => $observacao,
                ];
            }
            $dados += [
                'itens'         => $itens,
                'valores'       => $valores,
                'fornecimento'  => trim($_POST['fornecimento'] ?? ''),
                'valor_total'   => substr(trim($_POST['valor_total'] ?? ''), 0, 40),
                'obs_fiscal'    => trim($_POST['obs_fiscal'] ?? ''),
                'regime_tributario' => substr(trim($_POST['regime_tributario'] ?? 'Lucro Presumido'), 0, 100),
                'icms'          => substr(trim($_POST['icms'] ?? '18%'), 0, 20),
                'pis'           => substr(trim($_POST['pis'] ?? ''), 0, 20),
                'cofins'        => substr(trim($_POST['cofins'] ?? ''), 0, 20),
                'iss'           => substr(trim($_POST['iss'] ?? ''), 0, 20),
                'inss'          => substr(trim($_POST['inss'] ?? ''), 0, 20),
                'prazo_entrega' => trim($_POST['prazo_entrega'] ?? ''),
                'frete'         => substr(trim($_POST['frete'] ?? ''), 0, 255),
                'validade'      => substr(trim($_POST['validade'] ?? ''), 0, 255),
            ];
        }

        $json = json_encode($dados, JSON_UNESCAPED_UNICODE);

        if ($id > 0) {
            $db->prepare(
                "UPDATE propostas SET tipo=?, numero=?, revisao=?, data_proposta=?, cliente_nome=?,
                 cliente_contato=?, cliente_cnpj=?, objeto=?, dados=? WHERE id=?"
            )->execute([$tipo, $numero, $revisao, $dataProp, $clienteNome, $clienteContato, $clienteCnpj, $objeto, $json, $id]);
        } else {
            $db->prepare(
                "INSERT INTO propostas (tipo, numero, revisao, data_proposta, cliente_nome, cliente_contato, cliente_cnpj, objeto, dados)
                 VALUES (?,?,?,?,?,?,?,?,?)"
            )->execute([$tipo, $numero, $revisao, $dataProp, $clienteNome, $clienteContato, $clienteCnpj, $objeto, $json]);
            $id = (int)$db->lastInsertId();
        }

        redirect('/admin/propostas.php?id=' . $id . '&saved=1');
    }
}

// ── Determinar modo de exibição ────────────────────────────────────
$modo = 'lista';
$proposta = null;
$tipo = 'pequena';

if (isset($_GET['id'])) {
    $proposta = loadProposta((int)$_GET['id']);
    if ($proposta) { $modo = 'form'; $tipo = $proposta['tipo']; }
} elseif (isset($_GET['novo'])) {
    // A Proposta Técnica (grande) não é mais criada; as antigas seguem editáveis.
    $tipo = $_GET['novo'] === 'personalizada' ? 'personalizada' : 'pequena';
    $modo = 'form';
}
$TIPO_LABEL = ['grande' => 'Técnica (antiga)', 'pequena' => 'Padrão Comercial', 'personalizada' => 'Personalizada'];
$TIPO_BADGE = ['grande' => 'b-andamento', 'pequena' => 'b-novo', 'personalizada' => 'b-andamento'];

layout_start('Propostas Comerciais', 'propostas');
?>

<style>
.propostas-filtros{display:grid;grid-template-columns:minmax(0,2fr) minmax(180px,1fr) auto;gap:14px;align-items:end;margin-bottom:12px}
.propostas-filtros .fg{margin-bottom:0}
.propostas-filtros-acoes{display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding-bottom:4px}
@media(max-width:900px){.propostas-filtros{grid-template-columns:1fr}.propostas-filtros-acoes{padding-bottom:0}}
.valor-row textarea { min-height: 120px; line-height: 1.6; }
.text-format-tools{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:3px 0}
.text-format-tools .format-help{font-size:12px;color:var(--gray);line-height:1.4}
.text-format-tools button{font-weight:700}
.fg textarea.autogrow{overflow-y:auto}
.fg.ta-full{position:fixed;inset:16px;z-index:1000;margin:0;background:var(--surface);border:1px solid var(--line-2);border-radius:12px;padding:16px 18px;display:flex;flex-direction:column;box-shadow:0 20px 70px rgba(0,0,0,.55)}
.fg.ta-full textarea{flex:1;height:auto!important;max-height:none!important;font-size:15px;line-height:1.65;resize:none}
body.ta-full-open{overflow:hidden}
.md-help{font-size:12.5px;color:var(--gray);line-height:1.7;background:var(--surface-2);border:1px solid var(--line);border-radius:9px;padding:10px 14px;margin-bottom:14px}
.md-help code{background:var(--surface-3);padding:1px 6px;border-radius:5px;font-size:12px}
@media (max-width: 760px) {
  .valor-row { grid-template-columns: 1fr !important; align-items: stretch !important; }
  .valor-row .remove-row { margin-bottom: 14px !important; justify-self: start; }
}
</style>

<?php if (isset($_GET['saved'])): ?>
  <div class="alert alert-success">✔ Proposta salva com sucesso.</div>
<?php endif ?>
<?php if (isset($_GET['deleted'])): ?>
  <div class="alert alert-success">🗑 Proposta excluída.</div>
<?php endif ?>
<?php if (isset($_GET['erro']) && $_GET['erro'] === 'cliente'): ?>
  <div class="alert alert-error">⚠️ Informe o nome do cliente antes de salvar.</div>
<?php endif ?>

<?php if ($modo === 'lista'):
    $busca = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
    $padraoFiltro = is_string($_GET['padrao'] ?? null) ? $_GET['padrao'] : '';
    if (!in_array($padraoFiltro, ['grande', 'pequena', 'personalizada'], true)) $padraoFiltro = '';
    $sql = 'SELECT id, tipo, numero, cliente_nome, objeto, data_proposta, updated_at FROM propostas';
    $where = [];
    $params = [];
    if ($busca !== '') {
        $where[] = '(LOCATE(?, cliente_nome) > 0 OR LOCATE(?, numero) > 0 OR LOCATE(?, objeto) > 0)';
        array_push($params, $busca, $busca, $busca);
    }
    if ($padraoFiltro !== '') {
        $where[] = 'tipo = ?';
        $params[] = $padraoFiltro;
    }
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY updated_at DESC';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $lista = $stmt->fetchAll();
    $osPorProposta = [];
    try {
        foreach ($db->query('SELECT id, numero, proposta_id FROM producao_os WHERE proposta_id IS NOT NULL') as $o) $osPorProposta[(int)$o['proposta_id']] = $o;
    } catch (PDOException $e) { $osPorProposta = null; } // módulo de produção ainda não instalado
    $podeOs = $osPorProposta !== null && in_array($_SESSION['perfil'] ?? 'admin', ['admin', 'pcp'], true);
?>

<div class="alert alert-info">
  📄 Gere propostas no <strong>Padrão Comercial</strong> ou monte uma <strong>Personalizada</strong>, com títulos e textos livres.
  Preencha os dados do cliente e o conteúdo, depois abra a proposta para <strong>imprimir/baixar em PDF</strong>.
</div>

<div style="display:flex;gap:10px;margin-bottom:22px">
  <a href="/admin/propostas.php?novo=pequena" class="btn btn-primary">📄 Nova Proposta — Padrão Comercial</a>
  <a href="/admin/propostas.php?novo=personalizada" class="btn btn-secondary">✏️ Nova Proposta — Personalizada</a>
</div>

<div class="card">
  <div class="card-title">📑 Propostas Salvas</div>
  <form method="GET" action="/admin/propostas.php" class="propostas-filtros" role="search">
    <div class="fg">
      <label for="proposta-busca">Pesquisar propostas</label>
      <input id="proposta-busca" type="search" name="q" value="<?= e($busca) ?>" placeholder="Cliente, número ou descrição do orçamento">
    </div>
    <div class="fg">
      <label for="proposta-padrao">Padrão da proposta</label>
      <select id="proposta-padrao" name="padrao">
        <option value="">Todos</option>
        <option value="pequena" <?= $padraoFiltro === 'pequena' ? 'selected' : '' ?>>Padrão Comercial</option>
        <option value="personalizada" <?= $padraoFiltro === 'personalizada' ? 'selected' : '' ?>>Personalizada</option>
        <option value="grande" <?= $padraoFiltro === 'grande' ? 'selected' : '' ?>>Técnica (antigas)</option>
      </select>
    </div>
    <div class="propostas-filtros-acoes">
      <button type="submit" class="btn btn-primary btn-sm">Pesquisar</button>
      <?php if ($busca !== '' || $padraoFiltro !== ''): ?>
        <a href="/admin/propostas.php" class="btn btn-ghost btn-sm">Limpar filtros</a>
      <?php endif ?>
    </div>
  </form>
  <p style="font-size:13px;color:var(--gray);margin-bottom:16px"><?= count($lista) ?> proposta(s) encontrada(s).</p>
  <?php if (!$lista): ?>
    <div class="empty"><div class="empty-icon">📭</div><p><?= $busca !== '' || $padraoFiltro !== '' ? 'Nenhuma proposta encontrada para esses filtros.' : 'Nenhuma proposta criada ainda.' ?></p></div>
  <?php else: ?>
    <table>
      <thead><tr>
        <th>Cliente</th><th>Objeto</th><th>Padrão</th><th>Número</th><th>Data</th><th>Atualizada em</th><th></th>
      </tr></thead>
      <tbody>
        <?php foreach ($lista as $p): ?>
        <tr>
          <td class="td-name"><?= e($p['cliente_nome']) ?></td>
          <td style="font-size:13px"><?= e($p['objeto'] ?: '—') ?></td>
          <td><span class="badge <?= $TIPO_BADGE[$p['tipo']] ?? 'b-novo' ?>"><?= e($TIPO_LABEL[$p['tipo']] ?? $p['tipo']) ?></span></td>
          <td style="font-size:13px"><?= e($p['numero'] ?: '—') ?></td>
          <td style="font-size:12px;color:var(--gray)"><?= $p['data_proposta'] ? e(date('d/m/Y', strtotime($p['data_proposta']))) : '—' ?></td>
          <td style="font-size:12px;color:var(--gray)"><?= e(date('d/m/Y H:i', strtotime($p['updated_at']))) ?></td>
          <td style="display:flex;gap:6px">
            <a href="/admin/propostas.php?id=<?= (int)$p['id'] ?>" class="btn btn-secondary btn-sm">✏️ Editar</a>
            <a href="/admin/proposta-imprimir.php?id=<?= (int)$p['id'] ?>" target="_blank" class="btn btn-primary btn-sm">🖨️ PDF</a>
            <?php if ($podeOs): $osP = $osPorProposta[(int)$p['id']] ?? null; ?>
              <?php if ($osP): ?><a href="/admin/producao.php?os=<?= (int)$osP['id'] ?>" class="btn btn-ghost btn-sm" title="Abrir a OS desta proposta">OS <?= e($osP['numero']) ?></a>
              <?php else: ?><a href="/admin/producao.php?proposta=<?= (int)$p['id'] ?>" class="btn btn-ghost btn-sm" title="Cliente aprovou? Abra a OS já preenchida">+ Abrir OS</a><?php endif ?>
            <?php endif ?>
            <form method="POST" style="display:inline" data-confirm="Excluir esta proposta permanentemente?">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button type="submit" class="btn btn-danger btn-sm">🗑</button>
            </form>
          </td>
        </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  <?php endif ?>
</div>

<?php else:
    // ── Formulário (criação/edição) ─────────────────────────────────
    $defaults = match ($tipo) {
        'grande'        => defaultsGrande(),
        'personalizada' => defaultsPersonalizada(),
        default         => defaultsPequena(),
    };
    $d = $proposta ? array_merge($defaults, $proposta['dados']) : $defaults;
    if ($tipo === 'pequena' && $proposta && empty($proposta['dados']['valores']) && !empty($d['valor_total'])) {
        $d['valores'] = [['descricao' => 'Valor total da proposta', 'valor' => $d['valor_total']]];
    }
    $id = $proposta['id'] ?? 0;
    $numero  = $proposta['numero']  ?? '';
    $revisao = $proposta['revisao'] ?? '00';
    $dataProposta = $proposta['data_proposta'] ?? date('Y-m-d');
    $clienteNome    = $proposta['cliente_nome']    ?? '';
    $clienteContato = $proposta['cliente_contato'] ?? '';
    $clienteCnpj    = $proposta['cliente_cnpj']    ?? '';
    $objeto         = $proposta['objeto']          ?? '';
    $v = fn($k, $fb = '') => e((string)($d[$k] ?? $fb));
?>

<div style="display:flex;align-items:center;gap:10px;margin-bottom:18px">
  <a href="/admin/propostas.php" class="btn btn-ghost btn-sm">← Voltar</a>
  <span class="badge <?= $TIPO_BADGE[$tipo] ?? 'b-novo' ?>"><?= e($TIPO_LABEL[$tipo] ?? $tipo) ?></span>
  <?php if ($id): ?>
    <a href="/admin/proposta-imprimir.php?id=<?= (int)$id ?>" target="_blank" class="btn btn-primary btn-sm" style="margin-left:auto">🖨️ Abrir / Baixar PDF</a>
  <?php endif ?>
</div>

<form method="POST">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
  <input type="hidden" name="id" value="<?= (int)$id ?>">

  <div class="card">
    <div class="card-title">🏢 Dados do Cliente / Proposta</div>
    <div class="frow">
      <div class="fg"><label>Cliente (razão social)</label>
        <input type="text" name="cliente_nome" required maxlength="255" value="<?= e($clienteNome) ?>" placeholder="Ex: IMIC – Indústria Mecânica Irmãos Corgozinho">
      </div>
      <div class="fg"><label>A/C (contato)</label>
        <input type="text" name="cliente_contato" maxlength="255" value="<?= e($clienteContato) ?>" placeholder="Ex: Josiane">
      </div>
    </div>
    <div class="frow">
      <div class="fg"><label>CNPJ do cliente</label>
        <input type="text" name="cliente_cnpj" maxlength="30" value="<?= e($clienteCnpj) ?>">
      </div>
      <div class="fg"><label>Objeto / Título do serviço</label>
        <input type="text" name="objeto" maxlength="255" value="<?= e($objeto) ?>" placeholder="Ex: Fabricação de Estruturas Metálicas">
      </div>
    </div>
    <div class="frow">
      <div class="fg"><label>Número do orçamento</label>
        <input type="text" name="numero" maxlength="50" value="<?= e($numero) ?>" placeholder="Ex: AX-PTC-270126">
      </div>
      <div class="fg"><label>Revisão</label>
        <input type="text" name="revisao" maxlength="10" value="<?= e($revisao) ?>">
      </div>
    </div>
    <div class="fg" style="max-width:220px"><label>Data da proposta</label>
      <input type="date" name="data_proposta" value="<?= e($dataProposta) ?>">
    </div>
  </div>

  <?php if ($tipo === 'personalizada'): ?>

  <div class="card">
    <div class="card-title">🏷️ Título do Documento</div>
    <div class="fg"><label>Título exibido no topo da proposta</label>
      <input type="text" name="titulo_documento" id="titulo_documento" maxlength="120" value="<?= $v('titulo_documento') ?>" placeholder="Ex: PROPOSTA COMERCIAL">
    </div>
    <label style="display:flex;gap:8px;align-items:center;font-size:13.5px;cursor:pointer">
      <input type="checkbox" name="assinatura_padrao" value="1" <?= ($d['assinatura_padrao'] ?? '1') !== '0' ? 'checked' : '' ?>>
      Incluir assinatura padrão da AXION no final (desmarque se o seu texto já tiver a assinatura)
    </label>
  </div>

  <div class="card">
    <div class="card-title">📥 Colar Documento Inteiro (opcional)</div>
    <p style="font-size:13px;color:var(--gray);margin-bottom:10px">Cole aqui um documento pronto (ex.: gerado no ChatGPT/Claude). Cada título iniciado com <code>##</code> vira uma seção; o título com <code>#</code> vira o título do documento. As seções atuais serão substituídas.</p>
    <div class="fg"><label>Documento</label>
      <textarea id="import-doc" style="min-height:140px" placeholder="# PROPOSTA TÉCNICA E COMERCIAL&#10;&#10;## 1. Apresentação&#10;Texto...&#10;&#10;## 2. Escopo&#10;| Item | Descrição |&#10;|---|---|&#10;| 1 | ... |"></textarea>
    </div>
    <button type="button" id="import-doc-btn" class="btn btn-secondary btn-sm">✂️ Dividir em seções</button>
  </div>

  <div class="card">
    <div class="card-title">🧩 Seções da Proposta</div>
    <p style="font-size:13px;color:var(--gray);margin-bottom:10px">Crie quantas seções quiser, com o título e o texto que precisar. Use as setas para mudar a ordem. As seções são numeradas sozinhas no PDF (se o título já começar com número, ele é mantido).</p>
    <div class="md-help">
      <b>Formatação no modo Texto:</b>
      <code>### Subtítulo</code> &nbsp; <code>- item</code> lista &nbsp; <code>1. item</code> lista numerada &nbsp; <code>**negrito**</code> &nbsp; <code>*itálico*</code> &nbsp; <code>---</code> linha divisória<br>
      <b>Tabela:</b> uma linha por linha da tabela, colunas separadas por <code>|</code>. A 1ª linha é o cabeçalho e a 2ª é <code>|---|---|</code> (use <code>---:</code> para alinhar à direita, como valores).<br>
      Campos grandes: use <b>⛶ Tela cheia</b> para ler e editar com folga.
    </div>
    <div id="secoes-rows">
      <?php foreach (($d['secoes'] ?: defaultsPersonalizada()['secoes']) as $sec): ?>
      <div class="secao-row" style="border:1px solid rgba(255,255,255,.08);border-radius:10px;padding:14px;margin-bottom:12px">
        <div class="frow" style="grid-template-columns:minmax(0,3fr) minmax(140px,1fr);align-items:end">
          <div class="fg"><label>Título da seção</label>
            <input type="text" name="secao_titulo[]" maxlength="255" value="<?= e($sec['titulo'] ?? '') ?>" placeholder="Ex: Escopo do Fornecimento">
          </div>
          <div class="fg"><label>Formato</label>
            <select name="secao_formato[]">
              <option value="texto" <?= ($sec['formato'] ?? '') !== 'lista' ? 'selected' : '' ?>>Texto (com tabelas e listas)</option>
              <option value="lista" <?= ($sec['formato'] ?? '') === 'lista' ? 'selected' : '' ?>>Lista (uma linha por item)</option>
            </select>
          </div>
        </div>
        <div class="fg"><label>Conteúdo</label>
          <textarea name="secao_conteudo[]" style="min-height:110px"><?= e($sec['conteudo'] ?? '') ?></textarea>
        </div>
        <div style="display:flex;gap:6px">
          <button type="button" class="btn btn-ghost btn-sm move-up" title="Mover para cima">↑</button>
          <button type="button" class="btn btn-ghost btn-sm move-down" title="Mover para baixo">↓</button>
          <button type="button" class="btn btn-danger btn-sm remove-row">🗑 Remover seção</button>
        </div>
      </div>
      <?php endforeach ?>
    </div>
    <button type="button" id="add-secao" class="btn btn-ghost btn-sm">➕ Adicionar seção</button>
  </div>

  <?php endif ?>

  <?php if ($tipo === 'grande'): ?>

  <div class="card">
    <div class="card-title">📝 Apresentação e Objetivo</div>
    <div class="fg"><label>Texto de apresentação</label>
      <textarea name="apresentacao" style="min-height:110px"><?= $v('apresentacao') ?></textarea>
    </div>
    <div class="fg"><label>Objetivo</label>
      <textarea name="objetivo"><?= $v('objetivo') ?></textarea>
    </div>
  </div>

  <div class="card">
    <div class="card-title">📍 Endereços</div>
    <p style="font-size:12px;color:var(--gray);margin-bottom:10px">Entrega / fabricação:</p>
    <div class="frow">
      <div class="fg"><label>Rua</label><input type="text" name="end_entrega_rua" value="<?= $v('end_entrega_rua') ?>"></div>
      <div class="fg"><label>Bairro</label><input type="text" name="end_entrega_bairro" value="<?= $v('end_entrega_bairro') ?>"></div>
    </div>
    <div class="frow">
      <div class="fg"><label>Cidade</label><input type="text" name="end_entrega_cidade" value="<?= $v('end_entrega_cidade') ?>"></div>
      <div class="fg"><label>CEP</label><input type="text" name="end_entrega_cep" value="<?= $v('end_entrega_cep') ?>"></div>
    </div>
    <p style="font-size:12px;color:var(--gray);margin:14px 0 10px">Faturamento (sede administrativa):</p>
    <div class="frow">
      <div class="fg"><label>Rua</label><input type="text" name="end_fat_rua" value="<?= $v('end_fat_rua') ?>"></div>
      <div class="fg"><label>Bairro</label><input type="text" name="end_fat_bairro" value="<?= $v('end_fat_bairro') ?>"></div>
    </div>
    <div class="frow">
      <div class="fg"><label>Cidade</label><input type="text" name="end_fat_cidade" value="<?= $v('end_fat_cidade') ?>"></div>
      <div class="fg"><label>CEP</label><input type="text" name="end_fat_cep" value="<?= $v('end_fat_cep') ?>"></div>
    </div>
  </div>

  <div class="card">
    <div class="card-title">⚙️ Escopo dos Serviços</div>
    <div id="escopo-rows">
      <?php foreach ($d['escopo'] as $item): ?>
      <div class="escopo-row" style="border:1px solid rgba(255,255,255,.08);border-radius:10px;padding:14px;margin-bottom:12px">
        <div class="fg"><label>Título da etapa</label>
          <input type="text" name="escopo_titulo[]" value="<?= e($item['titulo']) ?>" placeholder="Ex: Montagem de Chapas de Desgaste">
        </div>
        <div class="fg"><label>Valor</label>
          <input type="text" name="escopo_valor[]" value="<?= e($item['valor']) ?>" placeholder="Ex: R$ 8,50 por quilo">
        </div>
        <div class="fg"><label>Descrição (uma linha por item)</label>
          <textarea name="escopo_corpo[]"><?= e($item['corpo']) ?></textarea>
        </div>
        <button type="button" class="btn btn-danger btn-sm remove-row">🗑 Remover etapa</button>
      </div>
      <?php endforeach ?>
    </div>
    <button type="button" id="add-escopo" class="btn btn-ghost btn-sm">➕ Adicionar etapa do escopo</button>
    <div class="fg" style="margin-top:16px"><label>Observações sobre o escopo (opcional — aparece separado, abaixo do escopo)</label>
      <textarea name="obs_escopo" placeholder="Ex: Informações complementares sobre o escopo"><?= $v('obs_escopo') ?></textarea>
    </div>
  </div>

  <div class="card">
    <div class="card-title">📦 Armazenamento e Embalagem</div>
    <div class="fg"><label>Texto</label>
      <textarea name="armazenamento"><?= $v('armazenamento') ?></textarea>
    </div>
    <div class="frow">
      <div class="fg"><label>Área coberta de pintura</label><input type="text" name="area_pintura" value="<?= $v('area_pintura') ?>"></div>
      <div class="fg"><label>Área externa</label><input type="text" name="area_externa" value="<?= $v('area_externa') ?>"></div>
    </div>
  </div>

  <div class="card">
    <div class="card-title">⏱️ Prazo de Execução</div>
    <div class="fg"><label>Texto</label>
      <textarea name="prazo_execucao"><?= $v('prazo_execucao') ?></textarea>
    </div>
    <div class="fg" style="max-width:260px"><label>Disponível para início em</label>
      <input type="text" name="data_inicio" value="<?= $v('data_inicio') ?>" placeholder="Ex: 03/02/2026">
    </div>
  </div>

  <?php endif ?>

  <?php if ($tipo === 'pequena'): ?>

  <div class="card">
    <div class="card-title">📝 Apresentação</div>
    <div class="fg"><label>Texto de apresentação</label>
      <textarea name="apresentacao" style="min-height:110px"><?= $v('apresentacao') ?></textarea>
    </div>
  </div>

  <div class="card">
    <div class="card-title">📦 Escopo de Fornecimento — Itens</div>
    <div id="itens-rows">
      <?php foreach ($d['itens'] as $item): ?>
      <div class="item-row frow" style="align-items:end;grid-template-columns:2fr 2fr 1fr auto">
        <div class="fg"><label>Descrição</label>
          <input type="text" name="item_desc[]" value="<?= e($item['descricao']) ?>" placeholder="Ex: Detalhe do Cone de Descarga">
        </div>
        <div class="fg"><label>Desenho / Referência</label>
          <input type="text" name="item_desenho[]" value="<?= e($item['desenho']) ?>">
        </div>
        <div class="fg" style="max-width:110px"><label>Posição</label>
          <input type="text" name="item_pos[]" value="<?= e($item['posicao']) ?>">
        </div>
        <button type="button" class="btn btn-danger btn-sm remove-row" style="margin-bottom:14px">🗑</button>
      </div>
      <?php endforeach ?>
    </div>
    <button type="button" id="add-item" class="btn btn-ghost btn-sm">➕ Adicionar item</button>
    <div class="fg" style="margin-top:16px"><label>O fornecimento contempla (uma linha por item)</label>
      <textarea name="fornecimento"><?= $v('fornecimento') ?></textarea>
    </div>
    <div class="fg"><label>Observações sobre o escopo (opcional — aparece separado, abaixo do escopo)</label>
      <textarea name="obs_escopo" placeholder="Ex: Informações complementares sobre o escopo"><?= $v('obs_escopo') ?></textarea>
    </div>
  </div>

  <div class="card">
    <div class="card-title">💰 Valor e Dados Fiscais</div>
    <p style="font-size:13px;color:var(--gray);margin-bottom:14px">Informe o valor e a quantidade de peças a que ele se refere. Use a observação para explicar a composição do preço e preencha o total manualmente.</p>
    <div id="valor-rows">
      <?php foreach (($d['valores'] ?? []) as $valor): ?>
      <div class="valor-row frow" style="align-items:end;grid-template-columns:minmax(0,2fr) minmax(100px,1fr) minmax(140px,1fr) auto;margin-bottom:10px">
        <div class="fg"><label>Descrição do valor</label><input type="text" name="valor_descricao[]" value="<?= e($valor['descricao'] ?? '') ?>" placeholder="Ex: Fabricação das estruturas"></div>
        <div class="fg"><label>Quantidade</label><input type="text" name="valor_quantidade[]" value="<?= e($valor['quantidade'] ?? '') ?>" placeholder="Ex: 10 peças"></div>
        <div class="fg"><label>Valor (R$)</label><input type="text" class="valor-money" name="valor_item[]" value="<?= e($valor['valor'] ?? '') ?>" placeholder="Ex: 18.500,00" inputmode="decimal"></div>
        <button type="button" class="btn btn-danger btn-sm remove-row" style="margin-bottom:14px">Remover</button>
        <div class="fg" style="grid-column:1 / -1"><label>Observação do valor</label><textarea name="valor_observacao[]" rows="4" placeholder="Ex: Valor referente ao lote de 10 peças"><?= e($valor['observacao'] ?? '') ?></textarea></div>
      </div>
      <?php endforeach ?>
    </div>
    <button type="button" id="add-valor" class="btn btn-ghost btn-sm">+ Adicionar valor</button>
    <div class="fg" style="margin-top:16px"><label>Valor total da proposta (R$)</label>
      <input type="text" name="valor_total" id="valor_total" value="<?= $v('valor_total') ?>" placeholder="Informe o valor total" inputmode="decimal">
    </div>
    <div class="frow">
      <div class="fg"><label>Regime Tributário</label><input type="text" name="regime_tributario" maxlength="100" value="<?= $v('regime_tributario') ?>"></div>
      <div class="fg"><label>ICMS</label><input type="text" name="icms" maxlength="20" value="<?= $v('icms') ?>"></div>
    </div>
    <div class="fg"><label>Observação fiscal</label>
      <textarea name="obs_fiscal"><?= $v('obs_fiscal') ?></textarea>
    </div>
    <div class="frow">
      <div class="fg"><label>PIS</label><input type="text" name="pis" value="<?= $v('pis') ?>"></div>
      <div class="fg"><label>COFINS</label><input type="text" name="cofins" value="<?= $v('cofins') ?>"></div>
    </div>
    <div class="frow">
      <div class="fg"><label>ISS</label><input type="text" name="iss" value="<?= $v('iss') ?>"></div>
      <div class="fg"><label>Retenção INSS</label><input type="text" name="inss" value="<?= $v('inss') ?>"></div>
    </div>
  </div>

  <div class="card">
    <div class="card-title">📋 Condições Comerciais</div>
    <div class="frow">
      <div class="fg"><label>Prazo de entrega</label>
        <textarea name="prazo_entrega"><?= $v('prazo_entrega') ?></textarea>
      </div>
      <div class="fg"><label>Frete</label>
        <input type="text" name="frete" value="<?= $v('frete') ?>">
      </div>
    </div>
    <div class="fg" style="max-width:320px"><label>Validade da proposta</label>
      <input type="text" name="validade" value="<?= $v('validade') ?>">
    </div>
  </div>

  <?php endif ?>

  <?php if ($tipo !== 'personalizada'): ?>
  <div class="card">
    <div class="card-title">💳 Condição de Pagamento e Material</div>
    <div class="fg"><label>Condição de pagamento (uma linha por item)</label>
      <textarea name="condicao_pagamento"><?= $v('condicao_pagamento') ?></textarea>
    </div>
    <div class="frow">
      <div class="fg"><label>Fornecimento de material</label>
        <select name="material">
          <option value="axion"   <?= ($d['material'] ?? '') === 'axion'   ? 'selected' : '' ?>>Material fornecido pela AXION</option>
          <option value="cliente" <?= ($d['material'] ?? '') === 'cliente' ? 'selected' : '' ?>>Material fornecido pelo CONTRATANTE</option>
          <option value="outro"   <?= ($d['material'] ?? '') === 'outro'   ? 'selected' : '' ?>>Outro (especificar)</option>
        </select>
      </div>
      <div class="fg"><label>Observação sobre o material (se "Outro")</label>
        <input type="text" name="material_obs" value="<?= $v('material_obs') ?>">
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-title">🚫 Exclusões de Fornecimento</div>
    <div class="fg"><label>Uma linha por item</label>
      <textarea name="exclusoes" style="min-height:110px"><?= $v('exclusoes') ?></textarea>
    </div>
  </div>

  <div class="card">
    <div class="card-title">🤝 Responsabilidades</div>
    <div class="frow">
      <div class="fg"><label>Responsabilidades da AXION (uma linha por item)</label>
        <textarea name="resp_contratada" style="min-height:110px"><?= $v('resp_contratada') ?></textarea>
      </div>
      <div class="fg"><label>Responsabilidades do Cliente (uma linha por item)</label>
        <textarea name="resp_contratante" style="min-height:110px"><?= $v('resp_contratante') ?></textarea>
      </div>
    </div>
  </div>

  <?php if ($tipo === 'grande'): ?>
  <div class="card">
    <div class="card-title">✅ Comentários Gerais e Assinatura</div>
    <div class="fg"><label>Comentários finais</label>
      <textarea name="comentarios"><?= $v('comentarios') ?></textarea>
    </div>
    <div class="frow">
      <div class="fg"><label>Responsável (nome)</label><input type="text" name="resp_nome" value="<?= $v('resp_nome') ?>"></div>
      <div class="fg"><label>Cargo</label><input type="text" name="resp_cargo" value="<?= $v('resp_cargo') ?>"></div>
    </div>
    <div class="frow">
      <div class="fg"><label>Telefone(s)</label><input type="text" name="resp_tel" value="<?= $v('resp_tel') ?>"></div>
      <div class="fg"><label>Cidade (assinatura)</label><input type="text" name="cidade_assinatura" value="<?= $v('cidade_assinatura') ?>"></div>
    </div>
  </div>
  <?php endif ?>

  <div class="card">
    <div class="card-title">🗒️ Observações</div>
    <div class="fg"><label>Observações adicionais (aparecem no fim da proposta)</label>
      <textarea name="observacoes" placeholder="Observações internas ou complementares para esta proposta"><?= $v('observacoes') ?></textarea>
    </div>
  </div>
  <?php endif ?>

  <div style="display:flex;gap:10px;margin-bottom:40px">
    <button type="submit" class="btn btn-primary">💾 Salvar Proposta</button>
    <a href="/admin/propostas.php" class="btn btn-ghost">Cancelar</a>
  </div>
</form>

<template id="tpl-escopo">
  <div class="escopo-row" style="border:1px solid rgba(255,255,255,.08);border-radius:10px;padding:14px;margin-bottom:12px">
    <div class="fg"><label>Título da etapa</label><input type="text" name="escopo_titulo[]" placeholder="Ex: Montagem de Chapas de Desgaste"></div>
    <div class="fg"><label>Valor</label><input type="text" name="escopo_valor[]" placeholder="Ex: R$ 8,50 por quilo"></div>
    <div class="fg"><label>Descrição (uma linha por item)</label><textarea name="escopo_corpo[]"></textarea></div>
    <button type="button" class="btn btn-danger btn-sm remove-row">🗑 Remover etapa</button>
  </div>
</template>

<template id="tpl-secao">
  <div class="secao-row" style="border:1px solid rgba(255,255,255,.08);border-radius:10px;padding:14px;margin-bottom:12px">
    <div class="frow" style="grid-template-columns:minmax(0,3fr) minmax(140px,1fr);align-items:end">
      <div class="fg"><label>Título da seção</label><input type="text" name="secao_titulo[]" maxlength="255" placeholder="Ex: Condições Comerciais"></div>
      <div class="fg"><label>Formato</label>
        <select name="secao_formato[]"><option value="texto">Texto (com tabelas e listas)</option><option value="lista">Lista (uma linha por item)</option></select>
      </div>
    </div>
    <div class="fg"><label>Conteúdo</label><textarea name="secao_conteudo[]" style="min-height:110px"></textarea></div>
    <div style="display:flex;gap:6px">
      <button type="button" class="btn btn-ghost btn-sm move-up" title="Mover para cima">↑</button>
      <button type="button" class="btn btn-ghost btn-sm move-down" title="Mover para baixo">↓</button>
      <button type="button" class="btn btn-danger btn-sm remove-row">🗑 Remover seção</button>
    </div>
  </div>
</template>

<template id="tpl-item">
  <div class="item-row frow" style="align-items:end;grid-template-columns:2fr 2fr 1fr auto">
    <div class="fg"><label>Descrição</label><input type="text" name="item_desc[]" placeholder="Ex: Detalhe do Cone de Descarga"></div>
    <div class="fg"><label>Desenho / Referência</label><input type="text" name="item_desenho[]"></div>
    <div class="fg" style="max-width:110px"><label>Posição</label><input type="text" name="item_pos[]"></div>
    <button type="button" class="btn btn-danger btn-sm remove-row" style="margin-bottom:14px">🗑</button>
  </div>
</template>

<template id="tpl-valor">
  <div class="valor-row frow" style="align-items:end;grid-template-columns:minmax(0,2fr) minmax(100px,1fr) minmax(140px,1fr) auto;margin-bottom:10px">
    <div class="fg"><label>Descrição do valor</label><input type="text" name="valor_descricao[]" placeholder="Ex: Montagem em campo"></div>
    <div class="fg"><label>Quantidade</label><input type="text" name="valor_quantidade[]" placeholder="Ex: 10 peças"></div>
    <div class="fg"><label>Valor (R$)</label><input type="text" class="valor-money" name="valor_item[]" placeholder="Ex: 8.750,00" inputmode="decimal"></div>
    <button type="button" class="btn btn-danger btn-sm remove-row" style="margin-bottom:14px">Remover</button>
    <div class="fg" style="grid-column:1 / -1"><label>Observação do valor</label><textarea name="valor_observacao[]" rows="4" placeholder="Ex: Valor referente ao lote de 10 peças"></textarea></div>
  </div>
</template>

<script src="/js/admin-propostas.js?v=20261208" defer></script>

<?php endif ?>

<?php layout_end(); ?>
