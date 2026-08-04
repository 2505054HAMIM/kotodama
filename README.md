# Kotodama (コトダマ) — Online Bookstore

A full-featured online bookstore web application built with **PHP** and **MySQL**, developed as a student project. The site is in Japanese and models a real e-commerce flow end to end.

Built **from scratch without a framework**, so every layer — database access, authentication and security — was written and reasoned about by hand.

## Features

- **User accounts** — signup/login with bcrypt password hashing (legacy passwords auto-upgraded on login)
- **Book catalog** — browse by genre and category, book detail pages with editions and rankings
- **Shopping cart & checkout** — cart management, address entry with Japanese postal-code lookup, purchase history
- **Favorites & reviews** — save favorite books, write and read reviews, review challenges
- **Reading logs** — track reading progress with a reading meter
- **Point system** — earn and spend points, coupons
- **Campaigns** — seasonal campaigns, lottery entries, winner management
- **Admin panel** — manage books, users, orders, campaigns, and contacts
- **FAQ & contact form**

## Security

- **SQL injection** — database access goes through PDO prepared statements
- **XSS** — user-generated content is escaped before being rendered
- **Password storage** — bcrypt hashing; legacy hashes are upgraded transparently on next login

## Tech stack

- PHP (PDO + MySQL)
- MySQL
- JavaScript (vanilla)
- HTML / CSS

## My role

A team of four — two Japanese students and two international students. I worked as the team leader and was responsible for the database design, the login/authentication flow and the security measures listed above, writing roughly 45% of the codebase.

## Getting started (XAMPP)

1. Clone this repo into `htdocs`.
2. Create a MySQL database named `kotodama` and a user `kotodama_user` / `kotodama_pass` (or edit the PDO connection strings).
3. Import the schema and seed data from `kotodama/sql/` (start with `kotodama.sql`, then the table seed files).
4. Open `http://localhost/s_kotodama/kotodama/` in your browser.

> Note: all user data in `sql/` is fictional seed data for development.

## Author

**Abu Bakor Siddik Hamim** — IT student in Osaka, Japan
GitHub: [@2505054HAMIM](https://github.com/2505054HAMIM)
