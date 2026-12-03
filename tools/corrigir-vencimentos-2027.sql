-- Executar na base axionindustria pelo phpMyAdmin.
-- Atualiza apenas vencimentos de parcelas que possuem uma correspondência única.
CREATE TEMPORARY TABLE axion_vencimentos_2027 (
    nfe VARCHAR(50) NOT NULL,
    parcela VARCHAR(20) NOT NULL,
    valor DECIMAL(12,2) NOT NULL,
    anterior DATE NOT NULL,
    correto DATE NOT NULL,
    PRIMARY KEY (nfe, parcela)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO axion_vencimentos_2027 (nfe, parcela, valor, anterior, correto) VALUES
    ('31799', '2/3', 910.64, '2026-01-04', '2027-01-04'),
    ('208', '2/3', 340.90, '2026-01-04', '2027-01-04'),
    ('974980', '3/3', 4793.16, '2026-01-05', '2027-01-05'),
    ('22', '2/2', 2300.00, '2026-01-10', '2027-01-10'),
    ('16070', '3/3', 876.70, '2026-01-11', '2027-01-11'),
    ('16070', '1/1', 849.65, '2026-01-11', '2027-01-11'),
    ('1689', '2/2', 1708.33, '2026-01-14', '2027-01-14'),
    ('1690', '2/2', 792.00, '2026-01-16', '2027-01-16'),
    ('366', '3/3', 752.51, '2026-01-17', '2027-01-17'),
    ('31799', '3/3', 910.64, '2026-02-04', '2027-02-04'),
    ('208', '3/3', 340.90, '2026-02-04', '2027-02-04');

START TRANSACTION;

UPDATE centro_lancamentos AS l
JOIN (
    SELECT MIN(origem.id) AS id, c.anterior, c.correto
    FROM axion_vencimentos_2027 AS c
    JOIN centro_lancamentos AS origem
      ON origem.nfe = c.nfe
     AND REPLACE(TRIM(origem.parcela), ' ', '') = c.parcela
     AND origem.tipo = 'SAIDA'
     AND origem.valor_saida = c.valor
     AND origem.vencimento IN (c.anterior, c.correto)
    GROUP BY c.nfe, c.parcela, c.anterior, c.correto
    HAVING COUNT(*) = 1
) AS correspondencia ON correspondencia.id = l.id AND l.vencimento = correspondencia.anterior
SET l.vencimento = correspondencia.correto;

SELECT ROW_COUNT() AS alteradas;

SELECT c.nfe, c.parcela, c.correto AS vencimento_esperado,
       CASE WHEN COUNT(l.id) = 0 THEN 'Não localizada'
            WHEN COUNT(l.id) > 1 THEN 'Correspondência duplicada'
            WHEN MAX(l.vencimento) = c.correto THEN 'Correto'
            ELSE 'Conferir'
       END AS verificacao
FROM axion_vencimentos_2027 AS c
LEFT JOIN centro_lancamentos AS l
  ON l.nfe = c.nfe
 AND REPLACE(TRIM(l.parcela), ' ', '') = c.parcela
 AND l.tipo = 'SAIDA'
 AND l.valor_saida = c.valor
 AND l.vencimento IN (c.anterior, c.correto)
GROUP BY c.nfe, c.parcela, c.correto
ORDER BY c.correto, c.nfe;

COMMIT;
DROP TEMPORARY TABLE axion_vencimentos_2027;
