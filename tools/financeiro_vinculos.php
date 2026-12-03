<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../admin/_config.php';
require_once __DIR__ . '/../admin/_folha_pagamentos.php';

$db = db();
if (!folhaVinculoDisponivel($db)) {
    try {
        $db->exec("ALTER TABLE centro_funcionarios ADD COLUMN
            vinculo ENUM('clt','empreiteiro','a_classificar') NOT NULL DEFAULT 'a_classificar'");
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) !== 1060) throw $error;
    }
}
echo "Vínculos habilitados.\n";
