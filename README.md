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

O ideal é clonar **fora** de `public_html`. Pelo Terminal do cPanel ou SSH:

```bash
cd ~ && git clone https://github.com/WemartMarketing/WemartPanel.git wemartpanel
```

Se o repositório for privado, cadastre antes uma *deploy key* (SSH) somente leitura no GitHub e use o endereço `git@github.com:WemartMarketing/WemartPanel.git`. Também é possível clonar pelo **Git Version Control** do cPanel.

### 3. Raiz pública

Escolha **uma** opção:

| Opção | Quando usar | Como fazer |
| --- | --- | --- |
| **A. Subdomínio (recomendada)** | Ex.: `painel.seudominio.com.br` | Em **Domains**, crie o subdomínio com a raiz do documento em `wemartpanel/public`. |
| **B. Link simbólico** | O painel é o único site do domínio principal | Faça backup de `public_html`, renomeie-a e crie o link: `ln -s ~/wemartpanel/public ~/public_html` |
| **C. Repositório em `public_html`** | A e B não são possíveis | Clone direto em `public_html` (vazia). O `.htaccess` da raiz direciona tudo para `public/` e bloqueia as pastas internas. |

Limitação da opção C: os arquivos internos ficam dentro da raiz pública, protegidos apenas pelas regras do Apache. Depois de instalar, confirme que `https://seudominio/config/config.example.php` responde 403 ou 404.

### 4. Configuração e segredos

O arquivo de configuração fica na pasta **acima** do repositório, fora da raiz pública e do Git:

```bash
cp ~/wemartpanel/config/config.example.php ~/wemart-panel-config.php && chmod 600 ~/wemart-panel-config.php
```

Gere a chave de criptografia:

```bash
php ~/wemartpanel/bin/generate-key.php
```

Edite `wemart-panel-config.php` e preencha `db`, `encryption_key` e a proteção de acesso (seção seguinte).

> **Guarde uma cópia segura da `encryption_key`.** Se ela for perdida ou alterada, os tokens salvos não podem mais ser lidos e precisam ser informados de novo.

Sem Terminal: copie o arquivo pelo Gerenciador de Arquivos e abra `https://seudominio/install.php`. Enquanto não existe configuração, a página mostra uma chave recém-gerada.

O painel procura a configuração nesta ordem: variável de ambiente `WEMART_PANEL_CONFIG`; `wemart-panel-config.php` na pasta acima do repositório; `config/config.php`. Se o repositório estiver em uma *subpasta* de `public_html`, a pasta de cima também é pública: prefira a opção A ou defina a variável de ambiente.

### 5. Tabelas

Use **uma** das formas. Todas podem ser repetidas sem apagar dados:

- **phpMyAdmin**: selecione o banco, abra **Importar** e envie `database/schema.sql`.
- **Navegador**: defina uma `install_key` de pelo menos 12 caracteres, abra `/install.php`, confira os requisitos e crie as tabelas. Depois deixe `install_key` vazia.
- **Terminal**:

```bash
php ~/wemartpanel/bin/install.php
```

Se o Terminal usar outra versão de PHP, chame a versão desejada, por exemplo `/opt/cpanel/ea-php82/root/usr/bin/php`.

### 6. Permissões

Pastas `755`, arquivos `644` e configuração `600`. Apenas `storage/logs` precisa de escrita pelo PHP.

## Proteção de acesso (faça antes de cadastrar contas)

O painel não tem login. Sem proteção, **qualquer pessoa com o endereço vê os dados e pode remover contas**. Os tokens nunca são exibidos, mas os números sim. Gere o hash de uma senha forte:

```bash
php ~/wemartpanel/bin/hash-password.php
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

A versão (`v27.0`), os endpoints e os campos ficam em `app/Meta/MetaApi.php`. A Meta desativa versões antigas periodicamente. Consulte o [changelog](https://developers.facebook.com/docs/marketing-api/marketing-api-changelog) e atualize a constante `VERSION`; o cache antigo é ignorado automaticamente.

## Atualizar o site

```bash
cd ~/wemartpanel && git pull
```

Não há build. Se uma atualização alterar `database/schema.sql`, importe-o novamente ou execute `php bin/install.php`.

O MultiPHP Manager pode acrescentar linhas a `public/.htaccess`. Se o `git pull` reclamar desse arquivo, preserve a alteração local:

```bash
git stash && git pull && git stash pop
```

A hospedagem não publica sozinha: é preciso executar o `git pull` ou usar **Update from Remote** no cPanel.

## Como os números são calculados

- **Campanhas ativas**: `effective_status = ACTIVE`. A Meta mantém esse status após a data de término, então campanhas (ou todos os conjuntos) já encerradas pela data são desconsideradas. As que não têm nenhum conjunto ativo aparecem com o aviso "Sem conjunto ativo".
- **Totais**: consideram as campanhas ativas agora. O gasto de campanhas pausadas ou encerradas não entra no investimento total, que por isso pode ser menor que o da conta no Gerenciador.
- **Resultado**: vem do campo oficial `results`, com a atribuição do conjunto de anúncios. Sem ele, o painel usa a meta de otimização do conjunto e lê **uma única** ação correspondente, sem somar ações equivalentes. Se os conjuntos tiverem metas diferentes, aparece "Vários tipos" e você pode escolher o tipo em **Configurar**.
- **Custo por resultado**: valor oficial da Meta quando disponível; senão, investimento dividido pelos resultados. Alcance e impressões usam custo por mil.
- **Custo médio consolidado**: investimento dividido pelos resultados, por tipo de resultado e moeda.
- **Cores**: comparam o custo em centavos. Sem resultados, a bolinha é cinza. Limites globais valem para contas em reais; em outra moeda, defina limites na campanha.
- **Períodos**: "Hoje", "Ontem" e os demais seguem o fuso de cada conta. "Últimos 7 dias" e "Últimos 30 dias" terminam ontem, como no Gerenciador. A Meta fornece até 37 meses.

## Atualização e cache

Os dados ficam em cache por conta e período: 10 minutos para períodos que incluem hoje e 6 horas para períodos encerrados (ajustável em `cache`). O botão **Atualizar dados** consulta a Meta na hora, no máximo uma vez por minuto por conta. Com a página aberta, o painel verifica novidades a cada 15 minutos.

Se a Meta falhar, os últimos dados continuam visíveis com o aviso "Dados desatualizados". Quando ela limita as consultas, o painel espera o tempo indicado.

## Segurança

- Tokens criptografados com AES-256-GCM; a chave fica fora do banco e do Git.
- O token vai à Meta no cabeçalho HTTP, nunca na URL, e nunca volta ao navegador.
- Logs e histórico são filtrados para remover credenciais.
- Consultas preparadas, validação no servidor, proteção contra CSRF e política de conteúdo restritiva.

## Estrutura

```
app/Meta/         comunicação com a Meta: versão, cliente HTTP, erros, consultas
app/Metrics/      períodos, tipos de resultado, normalização e classificação
app/Repository/   consultas ao banco
app/Service/      regras de contas e do painel, incluindo o cache
app/Http/         API JSON usada pela interface
app/Support/      configuração, criptografia, banco, logs, proteção de acesso
bin/              utilitários de linha de comando
config/           exemplo de configuração
database/         schema.sql
public/           única pasta que deve ser pública
storage/logs/     log de erros
tests/            testes e simulador da API (nunca usados em produção)
```

Para incluir campanhas pausadas no futuro, passe outros status a `MetaAdsService::campaigns()`, ajuste `DashboardService::running()` e use uma chave de cache por status.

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
