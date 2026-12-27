# Ani Torob Scraper

A WordPress/WooCommerce plugin that scrapes product data from Torob (a Persian price-comparison service) and syncs it into a WooCommerce store.

## Purpose

The plugin provides:
- Product crawling from Torob search results
- Price and stock synchronization
- Variation mapping for variable products
- Admin dashboard with logs, product tables, and crawler controls
- Cron-based automated updates

## Repository Structure

```
├── PROJECT-ROADMAP.md             # Authoritative project roadmap (phase governance)
├── plugin/
│   └── Ani-torob-scraper/       # Original plugin source
│       ├── torob-scraper.php    # Main plugin file
│       ├── admin/               # Admin UI, AJAX handlers, dashboard tabs
│       ├── assets/              # CSS and JS assets
│       └── includes/            # Core logic (scraper, cron, meta-box, REST API)
├── docs/
│   └── reference/
│       └── screenshots/         # Reference screenshots of the admin UI
├── .clinerules/                 # Project rules, skills, and conventions
├── reports/                     # Task and phase reports
├── .gitignore
└── README.md
```

## Project Roadmap

`PROJECT-ROADMAP.md` at the repository root is the **authoritative project roadmap**. It defines all project phases, their objectives, scope boundaries, execution order, deliverables, and completion criteria.

Phase execution requires explicit project-owner authorization. The roadmap describes approved plans; it does not independently authorize execution.

## Baseline Status

This repository contains the **original plugin source baseline** as of the initial commit. No refactoring, security remediation, architecture changes, or production-readiness assessment has been performed.

This tag (`v0.1.0-baseline`) serves as the reference point for all subsequent development and verification phases.

## Requirements

- WordPress 5.x+
- WooCommerce 5.x+
- PHP 7.4+
