# Kotodama (コトダマ) — Online Bookstore

A full-featured online bookstore web application built with **PHP** and **MySQL**, developed as a student project. The site is in Japanese and models a real e-commerce flow end to end.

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

## Tech stack

- PHP (PDO + MySQL)
- MySQL
- JavaScript (vanilla)
- HTML / CSS

## Getting started (XAMPP)

1. Clone this repo into `htdocs`.
2. Create a MySQL database named `kotodama` and a user `kotodama_user` / `kotodama_pass` (or edit the PDO connection strings).
3. Import the schema and seed data from `kotodama/sql/` (start with `kotodama.sql`, then the table seed files).
4. Open `http://localhost/s_kotodama/kotodama/` in your browser.

> Note: all user data in `sql/` is fictional seed data for development.

## Author

**Abu Bakor Siddik Hamim** — IT student in Osaka, Japan
GitHub: [@2505054HAMIM](https://github.com/2505054HAMIM)
