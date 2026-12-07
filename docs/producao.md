# Produção / PCP

## Ativação em instalação existente

1. Publicar os arquivos novos e alterados, incluindo `admin/_producao_files/.htaccess`.
2. Entrar com o administrador atual e acessar **Produção / PCP → Criar estrutura de produção**. É uma operação POST autenticada com CSRF; cria tabelas adicionais sem apagar o financeiro ou outros registros. Em instalações novas, `setup.php` também inclui essas tabelas.
3. Em **Usuários**, criar logins individuais com perfil PCP ou ajudante. Usuários anteriores sem perfil explícito continuam administradores. Ajudantes podem consultar produção e desenhos e alterar status/etapas; não podem importar, editar os dados técnicos, administrar usuários ou abrir as áreas antigas. PCP administra a produção sem acesso às áreas antigas.
4. Abrir a OS com confirmação e data da aprovação do cliente. O vínculo com uma proposta existente é opcional. Anexar desenhos e importar uma lista com prévia, ou cadastrar peças manualmente.

## Lista padronizada

Cabeçalhos: DATA, AVULSAS, DESCRIÇÃO DO MATERIAL, TAG, Nº DESENHO, QUANTIDADE, PESO, RESPONSÁVEL, Nº ROMANEIO, STATUS FABRICAÇÃO. GRD é aceito como alternativa a DATA. Revisão e etapas PREP, MONT, SOLDA, ACAB, PINT e EXD são opcionais. Responsável usa o login cadastrado; vazio significa não atribuído. Quantidade ausente é 1. Peso é **unitário em kg**, com até três casas decimais.

Modelos anteriores podem conter peso total, datas textuais inválidas ou totais com referências quebradas. A prévia mostra os dados interpretados, bloqueia erros de dados e exige confirmação de peso unitário antes de inserir. Divergências de embarque com fabricação incompleta geram avisos: o indicador de expedição não é aplicado, sem concluir etapas por suposição; etapas anteriores são preservadas. Responsável sem login correspondente fica sem vínculo e seu texto original permanece no histórico da peça. Esses avisos precisam de confirmação, não bloqueiam a importação e são guardados na auditoria. Não executa fórmulas; lê seus valores armazenados e recalcula os totais no sistema. O mesmo SHA-256 não pode ser importado duas vezes na mesma OS. Um arquivo alterado tem outro hash: para revisões, editar as peças existentes em vez de reimportar a lista inteira.

Importação requer extensões PHP ZIP, XMLReader e SimpleXML. Documentos requerem Fileinfo. Uploads limitados a 20 MB, sujeitos aos limites menores de `upload_max_filesize` e `post_max_size` da hospedagem. Pasta `admin/_producao_files` precisa ser gravável pelo PHP e bloqueada por seu `.htaccess`. Os downloads passam pela autenticação e são servidos como anexos; não expor essa pasta por outra rota.

## Avanço e pesos

Cada etapa aceita 0, 25, 50, 75 ou 100%. O avanço da peça pondera preparação 15%, montagem 25%, solda 25%, acabamento 10%, pintura 15% e expedição 10%.

O status não é escolhido à mão: ele sai das etapas. Sem nenhuma etapa → Pendente; alguma etapa iniciada → Preparação; pintura iniciada → Pintura; expedição iniciada (peça num romaneio aberto) → Romaneio; expedição 100% → Expedido. Expedição 100% conclui todas as etapas.

Peso total da linha = quantidade × peso unitário. Avanço da OS = soma(peso total da linha × avanço da linha) / peso total da OS. Se a OS ainda não tem peso, usa a média simples das peças.

## Tela da OS

- **Lista de OS**: cartões com avanço, prazo colorido (atrasada / vence em até 7 dias / no prazo), peças expedidas e peso. Abas Em andamento, Atrasadas, Concluídas, Todas e busca instantânea.
- **Cabeçalho da OS**: anel de avanço, peças expedidas/total e peso. Os números se atualizam sozinhos a cada alteração.
- **Filtros**: chips de status com contagem, busca por TAG/material/desenho/romaneio e filtro por responsável. Tudo filtra na hora, sem recarregar. A lista mostra 60 peças por vez ("Mostrar mais").
- **Toque na etapa**: cada bolinha avança 25%. Em 100%, um novo toque pergunta se quer zerar. A expedição (EXP) não muda pela bolinha: ela muda pelo romaneio.
- **Painel lateral**: clicar na peça abre o painel com todas as etapas e, para ADM/PCP, os dados técnicos. Ajudante vê os dados só para leitura e altera apenas as etapas de fabricação.
- **Ações em lote**: marcar peças mostra a barra com quantidade e peso selecionado: concluir uma etapa, atribuir responsável (ADM/PCP) e gerar romaneio (ADM/PCP).
- **Visões**: Lista, Quadro (colunas por status) e Modo galpão (botões grandes, para celular/tablet na fábrica). No celular a lista vira cartões.
- **Proposta → OS**: na lista de propostas, "+ Abrir OS" abre o formulário já preenchido com cliente e serviço. Depois o botão vira "OS 1234".
- **Painel inicial**: bloco Produção com as OS em andamento, ordenadas pelo prazo.

## Romaneio de expedição

1. Na lista, marcar peças **fabricadas** (preparação, montagem, solda e acabamento em 100%; a pintura é opcional, para peças que saem sem pintar) e clicar em **Gerar romaneio**. Informar data, transportador, placa e observação.
2. O sistema numera automaticamente (RM-0001, RM-0002…), marca as peças com expedição 50% (status Romaneio) e abre o documento para imprimir ou salvar em PDF.
3. Quando o caminhão sair, **Confirmar expedição** leva as peças a 100% (Expedido). **Cancelar romaneio** devolve as peças para a fabricação (expedição 0%).

Uma peça só entra em um romaneio aberto por vez. As tabelas `producao_romaneios` e `producao_romaneio_pecas` são criadas sozinhas no primeiro acesso à tela da OS.

## Auditoria e notificações

Alterações de peças usam transação, bloqueio de linha e número de versão para impedir sobreposição silenciosa de edições simultâneas. Auditoria guarda ID do usuário, login no momento da ação, antes, depois e horário. Desenhos e importações também geram eventos. Notificações internas são criadas para cada administrador/PCP ativo, com leitura individual e contador no menu, consultado a cada 30 segundos enquanto a página está visível. Novas alterações mostram um aviso com link para conferência. Não há envio por e-mail ou WhatsApp. O ajudante não altera permissões, histórico ou destinatários pelo formulário.

Histórico da OS e notificações têm paginação, mantendo as alterações antigas acessíveis. Não há exclusão de peças/OS ou edição da auditoria pela interface nesta versão. Usuários são desativados para preservar autoria.

## Validação

Executar com PHP disponível:

```
php tests/producao_test.php
php -l admin/producao.php
php -l admin/producao_acao.php
php -l admin/producao_romaneio.php
php -l admin/_producao_painel.php
php -l admin/producao_importar.php
php -l admin/_producao_xlsx.php
```

Antes de disponibilizar para a equipe, validar em banco de teste: ativação, perfis, acesso direto às URLs antigas, importação com prévia e repetição, dois editores da mesma peça, notificação para ADM e PCP, leitura individual, download protegido e recálculo de pesos. O ambiente de desenvolvimento desta entrega não possui PHP nem banco MySQL de teste; testes de interface não substituem esses testes de integração.
