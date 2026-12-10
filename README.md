# Sydor_AiConnector

## Purpose

Shared AI provider clients for Magento modules. Supports Google Gemini, Anthropic Claude, OpenAI and Perplexity.

## Business goals

Manage AI provider credentials in one place and reuse the same provider clients across Magento modules,
including Advanced Reports.

## Admin configuration

Go to **Stores > Configuration > Sydor > AI Providers** and enter the API key for each provider you use.
Magento stores the keys encrypted at the default scope. The admin role needs **AI Providers Configuration** access.

## Installation

Run these commands from the Magento project root. Move any existing copy of the module outside `app/code/`
before installing it with Composer.

```bash
composer config repositories.sydor-ai-connector vcs https://github.com/sydor-labs/module-ai-connector.git
composer require sydor-labs/module-ai-connector:^1.0
```

Once the package is listed on Packagist, run `composer require sydor-labs/module-ai-connector:^1.0`
with the default Composer repositories.

```bash
bin/magento module:enable Sydor_AiConnector
bin/magento setup:upgrade
bin/magento cache:clean
```
