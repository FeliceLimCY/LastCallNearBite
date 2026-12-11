# LastCallNearBite

A web-based hyperlocal food surplus marketplace connecting consumers with nearby stores to reduce food waste.

## Project Overview
- **Consumer Portal (`Main/`):** Location-based discovery, radius/category/halal filtering, map view, storefront browsing, and reservations.
- **Vendor Portal (`Vendor/`):** Surplus listing management, pickup verification, analytics, and profile/store settings.

## System Requirements
- XAMPP (Apache + PHP 8.x with PDO MySQL) or equivalent PHP/MySQL stack
- MySQL / MariaDB
- Google Maps JavaScript API key

## Installation & Database Setup
1. Copy the project into `C:\xampp\htdocs\LastCallNearBite`.
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. Open phpMyAdmin (`http://localhost/phpmyadmin`), create database `lastcall_nearbite`, and import `database/lastcall_nearbite.sql`.

## Configuration
1. Verify database connection settings in `base.php` / configuration files.
2. Add your Google Maps JavaScript API key in the map integration (`key=[REDACTED_API_KEY]`).

## Running the System
1. Ensure Apache and MySQL are running.
2. Visit `http://localhost/LastCallNearBite/Main/home.php` in your browser.
