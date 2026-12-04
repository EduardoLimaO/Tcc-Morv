# Verve Hall

Site mobile-first da Verve Hall, com HTML/CSS/JavaScript, Firebase Authentication e Hosting, API PHP e MySQL. O Firebase Hosting serve apenas arquivos estáticos; o PHP deve ser publicado em uma hospedagem separada com HTTPS.

## Requisitos

- PHP 8.1 ou superior, com `pdo_mysql`, `openssl`, `mbstring` e `json`.
- MySQL 8.0.16 ou superior.
- Composer para instalar `endroid/qr-code`, usado para gerar QR Codes SVG localmente.
- Projeto Firebase Authentication/Hosting.

## Banco de dados

Para criar uma instalação nova, importe [`verve_hall.sql`](./verve_hall.sql) no MySQL Workbench ou execute:

```powershell
Get-Content .\verve_hall.sql | mysql -u SEU_USUARIO -p
```

Para atualizar o esquema inicial já existente, selecione o banco `verve_hall` e execute uma única vez [`migrations/001_eventos_pedidos_e_ingressos.sql`](./migrations/001_eventos_pedidos_e_ingressos.sql).

O seed cria 12 eventos demonstrativos com datas calculadas a partir do dia de importação e lotes com estoque. Eles não representam uma agenda oficial. As imagens locais usadas pelo seed ficam em `public/img/events/optimized/`.

## Configuração local da API

1. Mantenha `api/config.php` somente no ambiente local/servidor. O arquivo está ignorado pelo Git e não deve ser commitado.
2. Se ele ainda não existir, copie o exemplo:

   ```powershell
   Copy-Item api/config.example.php api/config.php
   ```

3. Edite `api/config.php` e configure os dados do MySQL, o `firebase_project_id` (`vervehall`) e `site_origins` com a origem exata do site. O exemplo usa `https://vervehall.web.app`; acrescente o domínio Firebase/customizado que realmente publicar o site. Para desenvolvimento local, permita somente a origem local exata necessária, e remova-a do servidor de produção.
4. Instale as dependências PHP:

   ```powershell
   composer install --no-dev --optimize-autoloader
   ```

5. Publique o diretório `api/` em um servidor com PHP ativo. O `.htaccess` bloqueia acesso direto a arquivos internos em Apache 2.4; configure regra equivalente se o servidor usar Nginx. Não publique o projeto completo como diretório estático.
6. Configure PHP para encaminhar `Authorization: Bearer <Firebase ID token>` ao script. A API valida assinatura RS256, `kid`, expiração, emissor e audience do projeto Firebase antes de aceitar rotas protegidas.

Perfis são controlados exclusivamente pela coluna `usuarios.perfil`: `usuario`, `empresa`, `admin` e `portaria`. O cliente não pode informar ou alterar seu próprio papel. Para promover uma conta existente, use o UID obtido no Firebase Authentication:

```sql
UPDATE usuarios SET perfil = 'admin' WHERE firebase_uid = 'UID_FIREBASE';
```

Não há credenciais de usuário de teste no repositório. Crie uma conta no Firebase pelo site; o perfil é associado ao UID autenticado na primeira chamada válida à API. Configure papéis de teste somente no banco local/de demonstração.

## URL e CORS

Edite somente [`public/api-config.js`](./public/api-config.js) e substitua `https://api.example.invalid/api/` pela URL HTTPS absoluta real da hospedagem PHP, mantendo a barra final. O domínio da API não foi informado, então o valor atual é um placeholder intencional e não atende requisições reais.

O CORS aceita apenas as origens exatas listadas em `api/config.php` (`site_origins`). Não use `*`. Não crie rewrites do Firebase para PHP; o arquivo `firebase.json` não encaminha rotas para a API.

## Fluxos e endpoints

| Endpoint | Métodos | Acesso |
|---|---|---|
| `eventos.php` | GET lista com `q`, `data`, `categoria`, `pagina`, `limite`; `id` retorna detalhe e lotes | Público |
| `categorias.php` | GET | Público |
| `favoritos.php` | GET/POST/DELETE | Firebase Auth |
| `reservas.php` | POST, reserva estoque em transação e cria pedido pendente | Firebase Auth |
| `pedidos.php` | GET histórico; POST com `acao=cancelar` | Firebase Auth |
| `pagamentos_simulados.php` | POST, conclui etapa explicitamente simulada | Firebase Auth |
| `meus_ingressos.php`, `ingresso.php` | GET | Firebase Auth; somente o dono recebe QR |
| `validar_ingresso.php` | POST com QR completo | Papéis `admin` ou `portaria` |
| `avaliacoes.php` | GET público; POST vincula ingresso e pedido pagos | Firebase Auth e compra válida |
| `notificacoes.php` | GET/POST marcar lida | Firebase Auth |
| `perfil.php` | GET/POST/PUT | Firebase Auth; UID sempre vem do token |
| `contato.php`, `proposta_b2b.php` | POST | Público, validação no servidor |

O pedido começa como `pendente`. A interface informa **“Pagamento simulado (ambiente de demonstração)”** e só muda o estado para `pago` depois da ação explícita de concluir a demonstração. Nenhuma cobrança real é feita. Os estados de pedido são `pendente`, `pago`, `cancelado` e `expirado`; reservas vencem em 15 minutos e liberam estoque. Ingressos pendentes não recebem QR válido. O QR válido contém `VH1:{codigo}:{token}`; a validação de entrada é de uso único e exige papel autorizado.

Contato e propostas B2B são gravados no banco. O envio de e-mail não está conectado: a API informa isso ao confirmar uma proposta. Configure um provedor de e-mail antes de depender de notificações por e-mail.

## Publicação

### Site

Configure o projeto Firebase desejado e publique somente o Hosting:

```powershell
firebase deploy --only hosting
```

Confira se a origem publicada está em `site_origins` na API e se `public/api-config.js` aponta para o host HTTPS real da API.

### API

Publique `api/` em hospedagem própria com PHP/MySQL e HTTPS, instale dependências com Composer, crie `api/config.php` fora do Git e execute a migração no banco existente. O Firebase Hosting não executa PHP.

## Testes da API

Com a API e o banco ativos:

```powershell
php tests/api_smoke.php https://api.seu-dominio.com/api/
```

O script verifica endpoints públicos, códigos de erro de validação, autenticação obrigatória, detalhe de evento e, quando tokens são fornecidos, leituras autenticadas e acesso de `admin`/`portaria`. Para habilitar os casos autenticados:

```powershell
$env:VH_TEST_USER_ID_TOKEN = "ID_TOKEN_DE_CONTA_DE_TESTE"
$env:VH_TEST_ADMIN_ID_TOKEN = "ID_TOKEN_DE_CONTA_ADMIN_OU_PORTARIA"
php tests/api_smoke.php https://api.seu-dominio.com/api/
```

Use apenas tokens de contas descartáveis de teste e não os grave no repositório. Os testes não simulam pagamentos nem criam pedidos confirmados.
