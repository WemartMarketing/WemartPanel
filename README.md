# Wemart Society Painel

Painel de campanhas da Meta Ads para várias contas de anúncios: investimento, resultados, custo por resultado e classificação por cores. Feito em PHP, MySQL/MariaDB e JavaScript puro, para hospedagem compartilhada. **Não há build, Composer, Node.js, cron ou processo permanente em produção.**

## Requisitos

- PHP **8.1 ou superior**
- Extensões PHP: `curl`, `openssl`, `pdo_mysql`, `mbstring`, `json`
- MySQL 5.7+ ou MariaDB 10.3+
- Apache com `.htaccess` (padrão na HostGator)
- HTTPS ativo no domínio

## Instalação na HostGator

### 1. PHP e banco (cPanel)

1. Em **MultiPHP Manager**, selecione PHP 8.1 ou superior para o domínio.
2. Em **MySQL Databases**, crie um banco e um usuário, e dê ao usuário todos os privilégios nesse banco. O cPanel acrescenta um prefixo aos nomes; use os nomes completos.

### 2. Código

O `index.php` fica na raiz do repositório, então a pasta clonada **é** a pasta do site. Pelo Terminal do cPanel ou SSH, com `public_html` vazia (faça backup do que houver nela):

```bash
cd ~/public_html && git clone -b main https://github.com/WemartMarketing/WemartPanel.git .
```

Para usar um subdomínio, clone em uma pasta própria, como `~/wemartpanel`, e aponte a raiz do subdomínio para ela. Nesse caso, troque `~/public_html` por essa pasta nos comandos abaixo.

Se o repositório for privado, cadastre antes uma *deploy key* (SSH) somente leitura no GitHub e use o endereço `git@github.com:WemartMarketing/WemartPanel.git`.

### 3. Conferir as pastas internas

As pastas `app`, `bin`, `config`, `database`, `storage`, `tests` e `.git` ficam dentro da raiz pública e são protegidas pelo `.htaccess`. Depois de publicar, confirme que `https://seudominio/config/config.example.php` e `https://seudominio/.git/config` respondem 403 ou 404.

### 4. Configuração e segredos

O arquivo de configuração fica na pasta **acima** do repositório, fora da raiz pública e do Git. Com o site em `public_html`, é a sua pasta pessoal (`~`):

```bash
cp ~/public_html/config/config.example.php ~/wemart-panel-config.php && chmod 600 ~/wemart-panel-config.php
```

Gere a chave de criptografia:

```bash
php ~/public_html/bin/generate-key.php
```

Edite `wemart-panel-config.php` e preencha `db`, `encryption_key` e a proteção de acesso (seção seguinte).

> **Guarde uma cópia segura da `encryption_key`.** Se ela for perdida ou alterada, os tokens salvos não podem mais ser lidos e precisam ser informados de novo.

Sem Terminal: copie o arquivo pelo Gerenciador de Arquivos e abra `https://seudominio/install.php`. Enquanto não existe configuração, a página mostra uma chave recém-gerada.

O painel procura a configuração nesta ordem: variável de ambiente `WEMART_PANEL_CONFIG`; `wemart-panel-config.php` na pasta acima do repositório; `config/config.php`. Se o repositório estiver em uma *subpasta* de `public_html`, a pasta de cima também é pública: use `config/config.php`, que é bloqueado e ignorado pelo Git, ou defina a variável de ambiente.

### 5. Tabelas

Use **uma** das formas. Todas podem ser repetidas sem apagar dados:

- **phpMyAdmin**: selecione o banco, abra **Importar** e envie `database/schema.sql`.
- **Navegador**: defina uma `install_key` de pelo menos 12 caracteres, abra `/install.php`, confira os requisitos e crie as tabelas. Depois deixe `install_key` vazia.
- **Terminal**:

```bash
php ~/public_html/bin/install.php
```

Se o Terminal usar outra versão de PHP, chame a versão desejada, por exemplo `/opt/cpanel/ea-php82/root/usr/bin/php`.

### 6. Permissões

Pastas `755`, arquivos `644` e configuração `600`. Apenas `storage/logs` precisa de escrita pelo PHP.

## Proteção de acesso (faça antes de cadastrar contas)

O painel não tem login. Sem proteção, **qualquer pessoa com o endereço vê os dados e pode remover contas**. Os tokens nunca são exibidos, mas os números sim. Gere o hash de uma senha forte:

```bash
php ~/public_html/bin/hash-password.php
```

Preencha na configuração, usando aspas simples porque o hash contém `$`:

```php
'access' => [
    'http_auth' => ['user' => 'wemart', 'password_hash' => 'COLE_O_HASH_AQUI'],
    'allowed_ips' => [], // opcional: ['203.0.113.10']
],
```

O navegador passa a pedir usuário e senha. Prefira esta forma à **Privacidade de Diretório** do cPanel, que altera o `.htaccess` versionado e pode causar conflito no `git pull`.

Se a página responder 401 mesmo com a senha correta, o servidor não repassa o cabeçalho `Authorization` ao PHP. Peça ao suporte para habilitar `CGIPassAuth` ou use `allowed_ips`.

## Conectar a Meta Marketing API

A Meta não tem uma chave por conta de anúncios. Cada cadastro usa o **ID da conta** e um **token de acesso** autorizado a lê-la. Um mesmo token pode servir para várias contas.

Permissão necessária: **`ads_read`**. O painel apenas lê; `ads_management` também é aceito, mas não é preciso.

### Token recomendado: usuário do sistema

1. Em [developers.facebook.com](https://developers.facebook.com/apps), crie um aplicativo do tipo Empresa, vinculado ao portfólio empresarial, com o produto **API de Marketing**.
2. Em **Configurações do negócio > Usuários > Usuários do sistema**, crie um usuário do sistema.
3. Em **Atribuir ativos**, dê a ele acesso às contas de anúncios, com permissão de ver o desempenho, e ao aplicativo.
4. Clique em **Gerar token**, escolha o aplicativo e marque `ads_read`. Copie o token: ele só aparece uma vez.
5. No painel, abra **Contas de anúncios > Adicionar conta** e informe nome, ID (`act_...`) e token.

Para clientes com outro portfólio empresarial, compartilhe a conta com o seu portfólio como parceiro ou gere um token no portfólio do cliente. Dependendo de quem é dono da conta, o aplicativo pode precisar de acesso avançado a `ads_read`, obtido na análise do app.

Tokens do Explorador da Graph API servem para testar, mas vencem em pouco tempo. A opção **Exigir chave secreta do app** deve ficar desativada no aplicativo.

Ao cadastrar, o painel verifica o token, a permissão, o acesso à conta e uma leitura real de campanhas e métricas. Só então salva.

### Versão da API

A versão (`v27.0`), os endpoints e os campos de campanha ficam em `app/Meta/MetaApi.php`; os campos de métricas vêm de `app/Metrics/MetricCatalog.php`. A Meta desativa versões antigas periodicamente. Consulte o [changelog](https://developers.facebook.com/docs/marketing-api/marketing-api-changelog) e atualize a constante `VERSION`; o cache antigo é ignorado automaticamente.

## Atualizar o site

```bash
cd ~/public_html && git pull
```

Não há build. Se uma atualização alterar `database/schema.sql`, importe-o novamente ou execute `php bin/install.php`.

O MultiPHP Manager pode acrescentar linhas ao `.htaccess` da raiz. Se o `git pull` reclamar desse arquivo, preserve a alteração local:

```bash
git stash && git pull && git stash pop
```

A hospedagem não publica sozinha: é preciso executar o `git pull` ou usar **Update from Remote** no cPanel.

### Atualizar para a versão com "Personalizar painel"

Esta versão cria uma tabela, `wsp_settings`. Contas, tokens, limites e demais dados não são alterados. Depois do `git pull`, use **uma** das formas:

- **Terminal**: `php ~/public_html/bin/install.php`
- **phpMyAdmin**: importe `database/migrations/001_wsp_settings.sql`.

O painel funciona com a seleção padrão mesmo antes disso e tenta criar a tabela sozinho na primeira vez que a personalização é salva.

## Personalizar painel

No painel, clique em **Personalizar painel**, acima da lista de campanhas.

- Marque ou desmarque as métricas em **Métricas disponíveis**.
- Em **Em exibição**, arraste pela alça ou use as setas para mudar a ordem.
- **Restaurar ordem padrão** reordena o que está selecionado; **Restaurar seleção padrão** volta às sete métricas iniciais, na ordem inicial.
- A prévia muda na hora. Nada vale para o painel até clicar em **Salvar**.

A escolha fica no banco e vale para todas as contas e todas as pessoas que usam o painel.

Todas as métricas saem de `app/Metrics/MetricCatalog.php`. Para acrescentar uma, inclua uma linha em `DEFINITIONS`: a consulta à Meta, a tela e a tabela se ajustam sozinhas. A consulta traz sempre todos os campos do catálogo de uma vez, então mudar a seleção não gera novas chamadas à API.

## Campanhas inativas com atividade

O botão **Mostrar campanhas inativas com atividade** acrescenta, em um grupo separado, as campanhas que não estão ativas agora e que tiveram **gasto maior que zero ou resultados maiores que zero no período selecionado**. A regra é aplicada no servidor (`DashboardService::present()`). Vale o status da campanha, não o de conjuntos ou anúncios.

- "Encerrada" é a campanha que a Meta ainda marca como ativa, mas cuja data de término (ou a de todos os conjuntos) já passou.
- Resultado é o tipo que a campanha busca. Cliques ou impressões avulsos, sem gasto, não bastam para ela aparecer.
- Com o botão ligado, os totais do topo incluem essas campanhas. "Campanhas ativas" continua contando só as ativas.
- O botão fica gravado no navegador, como o período e as contas escolhidas.

## Como os números são calculados

- **Campanhas ativas**: `effective_status = ACTIVE`. A Meta mantém esse status após a data de término, então campanhas (ou todos os conjuntos) já encerradas pela data são desconsideradas. As que não têm nenhum conjunto ativo aparecem com o aviso "Sem conjunto ativo".
- **Totais**: consideram as campanhas ativas agora. As inativas só entram com o botão de inativas ligado; sem ele, o investimento total pode ser menor que o da conta no Gerenciador.
- **Resultado**: vem do campo oficial `results`, com a atribuição do conjunto de anúncios. Sem ele, o painel usa a meta de otimização do conjunto e lê **uma única** ação correspondente, sem somar ações equivalentes. Se os conjuntos tiverem metas diferentes, aparece "Vários tipos" e você pode escolher o tipo em **Configurar**.
- **Custo por resultado**: valor oficial da Meta quando disponível; senão, investimento dividido pelos resultados. Alcance e impressões usam custo por mil. Sem gasto, aparece "N/A".
- **CPC e CTR**: consideram cliques no link. As versões com todos os cliques são métricas separadas.
- **Orçamento**: valor atual da campanha. Quando ele fica nos conjuntos, é a soma dos conjuntos ligados. Diário e vitalício não são somados entre si.
- **"N/A"**: a Meta não informou o dado. Zero só aparece quando ela informou zero.
- **Custo médio consolidado**: investimento dividido pelos resultados, por tipo de resultado e moeda.
- **Cores**: comparam o custo em centavos. Sem resultados, a bolinha é cinza. Limites globais valem para contas em reais; em outra moeda, defina limites na campanha.
- **Períodos**: "Hoje", "Ontem" e os demais seguem o fuso de cada conta. "Últimos 7 dias" e "Últimos 30 dias" terminam ontem, como no Gerenciador. A Meta fornece até 37 meses.

## Atualização e cache

Os dados ficam em cache por conta e período: 10 minutos para períodos que incluem hoje e 6 horas para períodos encerrados (ajustável em `cache`). A consulta de inativas tem cache próprio de 10 minutos em qualquer período, porque depende do status atual. O botão **Atualizar dados** consulta a Meta na hora, no máximo uma vez por minuto por conta. Com a página aberta, o painel verifica novidades a cada 15 minutos.

Se a Meta falhar, os últimos dados continuam visíveis com o aviso "Dados desatualizados". Quando ela limita as consultas, o painel espera o tempo indicado.

## Segurança

- Tokens criptografados com AES-256-GCM; a chave fica fora do banco e do Git.
- O token vai à Meta no cabeçalho HTTP, nunca na URL, e nunca volta ao navegador.
- Logs e histórico são filtrados para remover credenciais.
- Consultas preparadas, validação no servidor, proteção contra CSRF e política de conteúdo restritiva.

## Estrutura

```
index.php         página do painel
api.php           API usada pela interface
install.php       instalação pelo navegador
assets/           CSS, JavaScript, fonte e ícone
app/Meta/         comunicação com a Meta: versão, cliente HTTP, erros, consultas
app/Metrics/      catálogo de métricas, status, períodos, tipos de resultado, normalização e classificação
app/Repository/   consultas ao banco
app/Service/      regras de contas e do painel, incluindo o cache
app/Http/         API JSON usada pela interface
app/Support/      configuração, criptografia, banco, logs, proteção de acesso
bin/              utilitários de linha de comando
config/           exemplo de configuração
database/         schema.sql e migrations/
storage/logs/     log de erros
tests/            testes e simulador da API (nunca usados em produção)
```

## Testes (desenvolvimento)

```bash
php tests/run.php
```

```bash
node --test tests/js/kpis.test.mjs
```

A integração usa um banco separado, **apagado e recriado a cada execução**, com nome terminado em `_test`. Defina `WSP_TEST_DB_HOST`, `WSP_TEST_DB_PORT`, `WSP_TEST_DB_NAME`, `WSP_TEST_DB_USER` e `WSP_TEST_DB_PASSWORD`.

Para ver a interface com dados simulados, use `environment => 'development'` e `meta.base_url` como descrito em `tests/mock-server.php`. O painel mostra uma faixa de aviso nesse modo.

## Problemas comuns

| Sintoma | O que verificar |
| --- | --- |
| Página em branco ou erro 500 | Versão do PHP (8.1+), `storage/logs/app.log` e `error_log` |
| "Não foi possível conectar ao banco" | Prefixo do cPanel no banco e no usuário, senha e privilégios |
| Redirecionamento infinito para HTTPS | Ative o AutoSSL; atrás de um proxy que usa HTTP até o servidor, use `force_https => false` e force HTTPS no proxy |
| "O token não tem permissão" | `ads_read` no token e conta atribuída ao usuário do sistema |
| Contas pedem token depois de uma migração | A `encryption_key` mudou; restaure a original |
