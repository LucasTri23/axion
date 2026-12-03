<?php
return [
    'centro_financeiro_emails' => "CREATE TABLE IF NOT EXISTS centro_financeiro_emails (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lancamento_id INT UNSIGNED NOT NULL,
        tipo ENUM('vencimento','pagamento') NOT NULL,
        lembrete_para DATE NULL,
        dados TEXT NOT NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        enviado_em DATETIME NULL,
        cancelado_em DATETIME NULL,
        UNIQUE KEY lembrete_unico (lancamento_id, tipo, lembrete_para),
        INDEX pendentes (enviado_em, cancelado_em, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
