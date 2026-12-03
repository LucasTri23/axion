# Financeiro do Axion na Locaweb

Em **Financeiro → Fluxo de caixa**, use **Cadastrar nota fiscal e parcelas** para informar fornecedor, NF, emissão, descrição e os vencimentos com seus respectivos valores. O sistema grava todas as parcelas em uma transação. Em **A pagar e receber**, quite ou reabra cada parcela individualmente.

**Custos fixos · Funcionários** reúne os cadastros e pagamentos por competência. A carga inicial preserva valores e vale-transporte e deixa o pagamento histórico como **A confirmar**. Cadastre chaves PIX pela ficha do funcionário após conferir o titular.

## Carga inicial

Mantenha o XLSX fora da pasta publicada e use o PHP CLI com ZIP, SimpleXML, XMLReader e mbstring.

```sh
php tools/financeiro_carga_inicial.php "/caminho-privado/planilha.xlsx"
```

A prévia lê **Fluxo de Caixa** e **Custos Fixos** e mostra apenas contagens, números das linhas e motivos de conferência. Saídas que a planilha representa com sinal negativo viram valores positivos na coluna de saídas do Axion. O campo de saldo e as outras abas ficam fora da carga. Revise as pendências antes de executar a importação.

```sh
php tools/financeiro_carga_inicial.php "/caminho-privado/planilha.xlsx" --aplicar
```

A carga exige que as tabelas de lançamentos e de folha estejam vazias. Execute-a antes de liberar o novo financeiro para uso. Em um ambiente que já contém registros, preserve o banco existente e faça a carga em uma base inicial separada para conferência antes de trocar a conexão de produção. As linhas ambíguas ficam na tela **Conferir planilha**, com a indicação da aba e da linha original.

## Resumo de e-mail

Na instalação existente, crie a tabela da fila antes de configurar o SMTP.

```sh
php tools/financeiro_email.php --instalar
```

Configure estas constantes no arquivo privado `admin/_secrets.php`. Use a conta do Gmail ou Google Workspace autorizada e sua senha de app, quando a organização permitir esse método.

```php
define('FINANCEIRO_SMTP_USUARIO', 'financeiro@example.com');
define('FINANCEIRO_SMTP_SENHA', 'senha-de-app');
define('FINANCEIRO_EMAIL_DESTINATARIOS', ['contas-a-pagar@example.com']);
```

No agendador da Locaweb, programe a execução diária do PHP CLI com caminhos absolutos e hora local conferida no painel. O PHP precisa ter cURL com suporte a SMTP e acesso de saída à porta 587.

```sh
php /caminho-do-axion/tools/financeiro_email.php
```

O resumo inclui parcelas de saída em aberto com vencimento no dia seguinte e confirmações de pagamentos registradas desde o último envio. Os destinatários são internos e configurados na hospedagem. A carga histórica não dispara confirmações e a fila mantém as baixas recentes pendentes se o SMTP falhar.
