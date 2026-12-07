# Financeiro do Axion na Locaweb

Em **Financeiro → Fluxo**, use **Cadastrar nota fiscal e parcelas** para informar fornecedor, NF, emissão, descrição e os vencimentos com seus respectivos valores. O sistema grava todas as parcelas em uma transação. Nas visões **A pagar** e **A receber**, quite ou reabra cada parcela individualmente.

Após a baixa, use **Ver conta paga** ou **Ver conta recebida** para abrir o lançamento destacado. Para consultar outras baixas, escolha **Pagas** em **A pagar** ou **Recebidas** em **A receber**.

Para quitar várias saídas, selecione as contas em **A pagar** e escolha **Marcar selecionadas como pagas**. A revisão lista as parcelas e o valor total antes da confirmação. As contas a receber ficam fora da baixa.

Use **Número da NF** para localizar os lançamentos e parcelas que têm exatamente o número informado.

**Funcionários** reúne os cadastros e pagamentos por competência, com filtros **CLT**, **Empreiteiro** e **A classificar**. A carga inicial preserva valores e vale-transporte e deixa o pagamento histórico como **A confirmar**. Cadastre chaves PIX pela ficha do funcionário após conferir o titular.

Para habilitar o campo de vínculo em um banco existente, execute uma vez por SSH na pasta do Axion:

```sh
php tools/financeiro_vinculos.php
```

Os cadastros existentes começam com **A classificar**. Abra a ficha e selecione o vínculo correspondente. Os pagamentos e as competências já cadastrados são preservados.

Abra **Funcionários → Folha mensal** e escolha a competência. O adiantamento previsto é dia 20 da competência, ou dia 18 quando o dia 20 cai num domingo. O fechamento é previsto para o quinto dia do mês seguinte contando de segunda a sábado. Para ajustar uma data, use **Gerenciar períodos e valores**.

Na folha mensal, **Marcar pago hoje** baixa o saldo daquele lançamento. **Marcar todos como pagos** permite informar a data e confirmar o total em aberto da competência antes da baixa.

## Carga inicial

Mantenha o XLSX fora da pasta publicada e use o PHP CLI com ZIP, SimpleXML, XMLReader e mbstring.

```sh
php tools/financeiro_carga_inicial.php "/caminho-privado/planilha.xlsx"
```

A prévia lê **Fluxo de Caixa** e **Custos Fixos** e mostra apenas contagens, números das linhas e motivos de conferência. Saídas que a planilha representa com sinal negativo viram valores positivos na coluna de saídas do Axion. O campo de saldo e as outras abas ficam fora da carga. Revise as pendências antes de executar a importação.

No fluxo, uma saída com o preenchimento verde-claro da planilha entra como **Paga**, inclusive com a coluna Situação vazia. A carga também preserva os lançamentos marcados com **OK**. A cor não atribui uma data de pagamento.

```sh
php tools/financeiro_carga_inicial.php "/caminho-privado/planilha.xlsx" --aplicar
```

A carga exige que as tabelas de lançamentos e de folha estejam vazias. Execute-a antes de liberar o novo financeiro para uso. Em um ambiente que já contém registros, preserve o banco existente e faça a carga em uma base inicial separada para conferência antes de trocar a conexão de produção. As linhas ambíguas ficam na tela **Conferir planilha**, com a indicação da aba e da linha original.

## Importar planilha (banco já em uso)

Em **Financeiro → Importar planilha** (`admin/financeiro_importar.php`, perfil admin), envie o XLSX atualizado. Nada é gravado antes da confirmação:

1. **Enviar**: o arquivo é lido e comparado com o banco. A prévia fica na sessão por 1 hora.
2. **Conferir**: a tela separa saídas pagas (verde ou OK), saídas em aberto, entradas, contas que a planilha já mostra como pagas e que o sistema ainda mostra em aberto (marcar como pagas), lançamentos já existentes e, por fim, funcionários e folha (Custos Fixos). Linhas com aviso ou com um lançamento parecido no banco começam desmarcadas.
3. **Aplicar**: grava só o que estiver marcado. Entradas entram sempre em aberto, para conferência uma a uma em Contas a receber. Pagamentos da folha entram como "a confirmar".

A comparação usa tipo, valor, parcela, vencimento e fornecedor; depois, NF; depois, emissão. Reenviar a mesma planilha não duplica nada. Na primeira importação, a coluna `funcao` é criada em `financeiro_funcionarios`. Os dados de cadastro (função, PIX, banco) só preenchem campos vazios. A importação não envia e-mails de baixa.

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
