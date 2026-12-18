<?php
require_once __DIR__ . '/_folha_lancamentos.php';

function financeiroEmailConfigurado(): bool {
    return defined('FINANCEIRO_SMTP_USUARIO') && defined('FINANCEIRO_SMTP_SENHA')
        && defined('FINANCEIRO_EMAIL_DESTINATARIOS')
        && FINANCEIRO_SMTP_USUARIO !== '' && FINANCEIRO_SMTP_SENHA !== ''
        && is_array(FINANCEIRO_EMAIL_DESTINATARIOS) && FINANCEIRO_EMAIL_DESTINATARIOS !== [];
}

function financeiroEmailDados(array $conta): string {
    return json_encode(array_intersect_key($conta, array_flip([
        'cliente_fornecedor', 'nfe', 'descricao', 'parcela', 'valor_saida', 'vencimento',
    ])), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
}

function financeiroAgendarBaixa(PDO $db, array $anterior, array $nova): void {
    // Toda mudança de situação de uma conta passa por aqui: mantém a folha em dia
    // quando a conta veio do lançamento mensal de funcionários.
    folhaSincronizarPeloFluxo($db, $anterior, $nova);
    if (!financeiroEmailConfigurado()) {
        return;
    }
    $anteriorPaga = $anterior['tipo'] === 'SAIDA' && strtoupper(trim($anterior['situacao'] ?? '')) === 'OK';
    $novaPaga = $nova['tipo'] === 'SAIDA' && strtoupper(trim($nova['situacao'] ?? '')) === 'OK';
    if ($novaPaga && !$anteriorPaga) {
        $db->prepare("INSERT INTO centro_financeiro_emails (lancamento_id, tipo, dados) VALUES (?, 'pagamento', ?)")
            ->execute([$anterior['id'], financeiroEmailDados($nova)]);
    } elseif (!$novaPaga && $anteriorPaga) {
        $db->prepare("UPDATE centro_financeiro_emails SET cancelado_em=CURRENT_TIMESTAMP
            WHERE lancamento_id=? AND tipo='pagamento' AND enviado_em IS NULL AND cancelado_em IS NULL")
            ->execute([$anterior['id']]);
    }
}

function financeiroEnviarResumo(string $assunto, string $texto): void {
    $de = FINANCEIRO_SMTP_USUARIO;
    $destinatarios = array_values(array_unique(FINANCEIRO_EMAIL_DESTINATARIOS));
    foreach ([$de, ...$destinatarios] as $address) {
        if (!is_string($address) || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Confira os endereços configurados para o financeiro.');
        }
    }
    $message = "From: Axion Financeiro <{$de}>\r\n"
        . 'To: ' . implode(', ', $destinatarios) . "\r\n"
        . 'Date: ' . date(DATE_RFC2822) . "\r\n"
        . 'Subject: =?UTF-8?B?' . base64_encode($assunto) . "?=\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($texto));
    $stream = fopen('php://memory', 'w+b');
    fwrite($stream, $message);
    rewind($stream);
    $curl = curl_init('smtp://smtp.gmail.com:587');
    try {
        curl_setopt_array($curl, [
            CURLOPT_USERNAME => $de,
            CURLOPT_PASSWORD => FINANCEIRO_SMTP_SENHA,
            CURLOPT_USE_SSL => CURLUSESSL_ALL,
            CURLOPT_MAIL_FROM => '<' . $de . '>',
            CURLOPT_MAIL_RCPT => array_map(static fn($address) => '<' . $address . '>', $destinatarios),
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $stream,
            CURLOPT_INFILESIZE => strlen($message),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_RETURNTRANSFER => true,
        ]);
        if (curl_exec($curl) === false) {
            throw new RuntimeException('O SMTP do Google não confirmou a entrega. Código cURL ' . curl_errno($curl) . '.');
        }
    } finally {
        curl_close($curl);
        fclose($stream);
    }
}
