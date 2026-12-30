# NicheKit

NicheKit is a PHP and MySQL-based business management web application prototype for small businesses. This repository snapshot includes customer management, product and inventory management, point-of-sale checkout, and a business dashboard.

> **Project status:** Portfolio / ongoing development project. This snapshot is not presented as a production-ready commercial release. Review the known limitations and test in a staging environment before deployment.

## Included features

- Business registration and user authentication
- Business-scoped customer records and purchase history
- Product catalogue with selling price, cost, stock, and low-stock threshold
- Point-of-sale workflow with cart, customer lookup, product search, and checkout
- Stock deduction and stock movement records during completed sales
- Dashboard metrics for revenue, gross profit, customer count, low-stock products, and recent sales
- JSON endpoints for customer lookup, product search, and customer history
- CSRF protections, prepared SQL statements, login throttling, and tenant-scoped queries in the included implementation

## Technology

- PHP
- MySQL / MariaDB
- PDO
- JavaScript
- HTML and CSS
- Apache / LiteSpeed-compatible `.htaccess` rules

## Setup (local or staging)

1. Create a MySQL or MariaDB database and a dedicated database user.
2. Import `database.sql` into the database.
3. Copy `config.example.php` to `config.php`.
4. Set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in `config.php`.
5. Configure the web server document root to this `public_html` directory.
6. Ensure PHP has the PDO MySQL extension enabled.
7. Open the site and create a business account through the registration page.

Never commit `config.php`, real credentials, production database exports, customer data, or session files. The repository `.gitignore` excludes local configuration.

## Main application areas

- `index.php` — public landing page
- `register.php`, `login.php`, `logout.php` — authentication and business registration
- `dashboard.php` — business overview
- `clients.php` — customer records and purchase history
- `products.php` — product and stock management
- `sales.php` — point-of-sale checkout
- `api.php` — read-only JSON lookup endpoints
- `includes/` — database, authentication, layout, and shared helpers
- `assets/` — styles, scripts, and brand assets
- `database.sql` — initial database schema

## Known limitations / next steps

- The included snapshot has not been independently tested against a clean production-like environment as part of this packaging step.
- The live deployment previously experienced intermittent navigation delays / HTTP 500 errors; performance and session/database behaviour still need reproducible load testing.
- The `.well-known/mcp/server-card.json` metadata from the hosting deployment is intentionally not included in this portfolio package; its advertised endpoint should be verified before publishing any MCP integration claim.
- Review public landing-page contact details and navigation links before presenting the site publicly; some appear to be placeholders or refer to pages not included in this snapshot.
- Add automated tests, deployment documentation, and a repeatable backup/restore procedure.
- Review all security controls and dependencies before any real customer data is used.

## License

All rights reserved unless a separate license is added by the project owner. No permission to redistribute or commercially reuse the source is granted by this README.



<img width="1893" height="904" alt="Ekran görüntüsü 2026-12-30 122738" src="https://github.com/user-attachments/assets/bb92454e-e003-4d38-9b8f-d535d59d4dc2" />
<img width="1895" height="900" alt="Ekran görüntüsü 2026-12-30 125148" src="https://github.com/user-attachments/assets/56d9dd20-5b25-4ada-9362-91c5e2651034" />
<img width="1907" height="900" alt="Ekran görüntüsü 2026-12-30 125009" src="https://github.com/user-attachments/assets/48817731-fb76-4f79-bc63-9503be90ad1a" />
<img width="1907" height="892" alt="Ekran görüntüsü 2026-12-30 124837" src="https://github.com/user-attachments/assets/2b310fd6-c152-4e33-868c-e1510ffcf3e6" />
<img width="1915" height="901" alt="Ekran görüntüsü 2026-12-30 124712" src="https://github.com/user-attachments/assets/b0ffbb82-845d-49b7-a698-b1b13f970539" />

