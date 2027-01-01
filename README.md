<div align="center">

# Bikri Hub — বিক্রি হাব

### Bangladeshi dropshipping e-commerce shop built with Laravel

<img alt="Laravel" src="https://img.shields.io/badge/Laravel-FF2D20?style=flat-square&logo=laravel&logoColor=white"> <img alt="PHP" src="https://img.shields.io/badge/PHP-777BB4?style=flat-square&logo=php&logoColor=white"> <img alt="Livewire" src="https://img.shields.io/badge/Livewire-4E56A6?style=flat-square"> <img alt="MariaDB" src="https://img.shields.io/badge/MariaDB-003545?style=flat-square&logo=mariadb&logoColor=white"> <a href="https://bikrihub.dpdns.org"><img alt="Live" src="https://img.shields.io/badge/Live-Visit-2563eb?style=flat-square"></a>

<p><a href="https://bikrihub.dpdns.org"><strong>Live site</strong></a> · <a href="https://github.com/yeasin-dev-bd/Bikrihub"><strong>Repository</strong></a></p>

</div>

---

## About

Bikri Hub is a Bangladeshi dropshipping e-commerce shop for men's and women's outfits and gadgets. Customers can browse by category, choose a size or colour, and order with guest checkout and Cash on Delivery anywhere in Bangladesh.

The application is built on the open-source [HelloSquare](https://github.com/Jahid15/hellosquare) platform, customised for Bikri Hub with its own catalogue, categories, delivery zones, SEO, tracking, and admin workflow.

## Features

- Men's outfits, women's outfits, and gadgets with type-based category feeds
- Separate listing per colour/design, with related designs shown on each product page
- Required size/colour selection before Add to Cart or Buy Now
- Guest checkout with Cash on Delivery and district/thana delivery charges
- Admin panel for products, categories, orders, banners, pages, and settings
- Delivery Status tracking for supplier submission through to delivery
- Landing pages for featured products
- SEO: unique titles/descriptions, structured data, sitemap, and Open Graph previews
- Meta Pixel and Google Analytics 4 integration
- Catalogue caching for faster homepage and category pages

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.4, Laravel, Livewire |
| Frontend | Blade, Alpine.js, Tailwind CSS, Vite |
| Database | MariaDB |
| Server | Nginx, PHP-FPM, Cloudflare Tunnel |

## Local Development

Requirements: PHP 8.4, Composer, Node.js, and MariaDB/MySQL.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Configure your database credentials in `.env`, then run:

```bash
php artisan migrate
npm run build
php artisan serve
```

Never commit a real `.env` file or production credentials.

## Licence

This project is based on HelloSquare and is distributed under the GNU Affero General Public License v3.0. See [LICENSE](LICENSE) and [NOTICE](NOTICE). The required credit — **Powered by HelloSquare, by Jahid Ibna Sinha** — is retained in the shop footer.

---

<div align="center">

<sub>Built by <a href="https://github.com/yeasin-dev-bd">Yeasin Arafat</a> · Made in Bangladesh</sub>

</div>
