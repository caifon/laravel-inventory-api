# API de Gestão de Estoque — Laravel + PHPUnit

API RESTful em PHP 8.3 com Laravel 13 e MySQL: cadastro de produtos e categorias, movimentações de entrada e saída e consultas de estoque com Eloquent. Testes de integração com PHPUnit validando as queries contra o banco, usando `RefreshDatabase` e factories para isolar cada teste. Ambiente com Docker Compose (app + MySQL 8).

## Stack

- PHP 8.3, Laravel 13, Eloquent ORM
- MySQL 8 (Docker/produção); SQLite nos testes e na execução local sem Docker — migrations e queries são portáveis entre os dois
- PHPUnit 12, factories e seeders
- Docker + Docker Compose

## Como rodar

### Com Docker (MySQL)

```bash
docker compose up -d --build
docker compose exec app php artisan migrate --seed
# API em http://localhost:8000/api
```

> Nota honesta: o `docker-compose.yml` e o `Dockerfile` estão completos, mas não foram executados no ambiente onde este projeto foi montado (sem Docker disponível). A suíte de testes e o seed foram validados em SQLite; as queries usam SQL padrão compatível com MySQL.

### Local sem Docker (SQLite)

Linux/macOS:

```bash
composer install
cp .env.example .env
# no .env: DB_CONNECTION=sqlite (e apague/comente as linhas DB_HOST etc.)
touch database/database.sqlite
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Windows (PowerShell):

```powershell
composer install
Copy-Item .env.example .env
# no .env: DB_CONNECTION=sqlite
New-Item database\database.sqlite -ItemType File
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

## Decisão de modelagem: o saldo

O saldo fica numa coluna `current_stock` em `products`, atualizada **na mesma transação** que grava a movimentação, com `lockForUpdate` no produto para duas saídas simultâneas não furarem o saldo (`app/Services/StockService.php`).

Alternativa considerada: calcular o saldo somando as movimentações a cada consulta. É sempre consistente, mas fica caro conforme o histórico cresce e complica o filtro "estoque baixo". Com a coluna, a leitura é O(1) — e para não confiar cegamente nela, existe o relatório `GET /api/reports/balance-check`, que recalcula o saldo por agregação e compara com a coluna. Divergência aparece como `difference != 0`.

Regras que decorrem disso:

- Saída maior que o saldo retorna **422** e não grava nada (rollback provado em teste).
- `current_stock` não é editável pelo `PATCH /products/{id}`: saldo só muda via movimentação, para o histórico fechar.
- Produto/categoria com histórico não pode ser excluído (422); desativa-se com `active=false`.

## Endpoints

| Método | Rota | Descrição |
|---|---|---|
| GET/POST | `/api/categories` | Lista (busca, paginação, `products_count`) e cria |
| GET/PATCH/DELETE | `/api/categories/{id}` | Detalhe, edição, exclusão (bloqueada com produtos) |
| GET/POST | `/api/products` | Lista com filtros `category_id`, `search`, `low_stock=1`, paginação |
| GET/PATCH/DELETE | `/api/products/{id}` | Detalhe, edição (sem saldo), exclusão (bloqueada com movimentações) |
| GET | `/api/products/{id}/stock` | Saldo, mínimo, `below_minimum` e últimas 10 movimentações |
| GET/POST | `/api/stock-movements` | Lista com filtros `product_id`, `type`, `from`/`to`; registra entrada/saída transacional |
| GET | `/api/reports/low-stock` | Produtos abaixo do mínimo, com categoria (JOIN) |
| GET | `/api/reports/movements-summary?min_movements=2` | Entradas/saídas por produto e mês (SUM CASE + GROUP BY + HAVING) |
| GET | `/api/reports/category-stock-value` | Valor em estoque por categoria (LEFT JOIN + SUM preço×estoque) |
| GET | `/api/reports/balance-check` | Saldo da coluna vs saldo recalculado das movimentações |

Exemplos:

```bash
curl -X POST localhost:8000/api/stock-movements -H 'Content-Type: application/json' \
  -d '{"product_id":1,"type":"entrada","quantity":100,"reason":"Compra fornecedor"}'

curl -X POST localhost:8000/api/stock-movements -H 'Content-Type: application/json' \
  -d '{"product_id":1,"type":"saida","quantity":9999}'
# 422: Estoque insuficiente: saldo atual ..., saída solicitada 9999.

curl localhost:8000/api/reports/low-stock
```

Resposta real do relatório de estoque baixo após o seed:

```json
{"data":[{"id":7,"sku":"LIM-001","name":"Detergente neutro 500ml",
"current_stock":35,"minimum_stock":50,"category_name":"Limpeza"}]}
```

## As queries dos relatórios

Resumo de movimentações por produto/mês — `SUM(CASE WHEN ...)` separa entrada e saída numa passada só, e o `HAVING` filtra depois da agregação (o `WHERE` não enxerga o resultado do `SUM`):

```sql
SELECT p.id AS product_id, p.sku, substr(m.occurred_at, 1, 7) AS month,
  SUM(CASE WHEN m.type = 'entrada' THEN m.quantity ELSE 0 END) AS total_in,
  SUM(CASE WHEN m.type = 'saida'   THEN m.quantity ELSE 0 END) AS total_out,
  COUNT(*) AS movements_count
FROM stock_movements m
JOIN products p ON p.id = m.product_id
GROUP BY p.id, p.sku, month
HAVING movements_count >= ?;
```

Valor por categoria — `LEFT JOIN` para categoria sem produto aparecer zerada, `COALESCE` para o `SUM` de conjunto vazio não virar `NULL`:

```sql
SELECT c.name AS category_name, COUNT(p.id) AS products_count,
  COALESCE(SUM(p.price * p.current_stock), 0) AS stock_value
FROM categories c
LEFT JOIN products p ON p.category_id = c.id
GROUP BY c.id, c.name
ORDER BY stock_value DESC;
```

Conferência de saldo — agregação com sinal sobre o histórico, comparada à coluna:

```sql
SELECT p.sku, p.current_stock,
  COALESCE(SUM(CASE WHEN m.type = 'entrada' THEN m.quantity
                    WHEN m.type = 'saida'   THEN -m.quantity
                    ELSE 0 END), 0) AS calculated_stock
FROM products p
LEFT JOIN stock_movements m ON m.product_id = p.id
GROUP BY p.id, p.sku, p.current_stock;
```

Índices criados nas migrations: `products.sku` unique, `products.category_id`, `products(active, current_stock)`, `stock_movements(product_id, occurred_at)` e `stock_movements(type, occurred_at)` — os pares que os filtros e relatórios realmente usam.

## Testes

```bash
php artisan test
```

**25 testes, 83 assertions, todos verdes.** Cobertura: CRUD e validações de categorias/produtos (SKU e slug únicos, exclusão bloqueada), entrada/saída atualizando saldo, saída sem saldo retornando 422 sem gravar nada, rollback no serviço, os quatro relatórios com dados controlados via factories (incluindo o filtro `HAVING` e a conferência de saldo) e isolamento com `RefreshDatabase` (SQLite em memória).

## Estrutura

```
app/Enums/StockMovementType.php     entrada/saida tipado, com sinal do saldo
app/Models/                         Category, Product, StockMovement (+ scopes)
app/Services/StockService.php       regra de estoque: transação + lockForUpdate
app/Services/ReportService.php      queries agregadas dos relatórios
app/Http/Controllers/Api/           controllers finos, delegam ao serviço
app/Http/Requests/                  validação de entrada (FormRequests)
app/Http/Resources/                 formato das respostas JSON
database/factories|seeders          dados fictícios realistas
tests/Feature/                      suíte PHPUnit de integração
```

## Limitações honestas

- Sem autenticação: é API de estudo local; em produção entraria Sanctum ou similar.
- O compose não foi executado no ambiente de montagem (ver nota acima); validado em SQLite.
- Relatórios sem paginação/cache: com volume real, o resumo mensal pediria índice composto ou tabela de fechamento.
- Concorrência: o `lockForUpdate` protege a saída simultânea no MySQL; no SQLite o lock é do banco inteiro, suficiente para teste.
