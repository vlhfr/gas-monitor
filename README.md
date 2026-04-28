# Installation

## Requirements

- PHP 8.2+, extensions `ctype` and `iconv`
- Composer
- SQLite (used by default, bundled with PHP)

## 1. Dependencies

```bash
composer install
```

## 2. Configuration

Create a `.env.local` file at the project root:

```dotenv
APP_SECRET=changeme

# One or more wallet addresses (comma-separated)
WALLET_ADDRESS=0xYOUR_ADDRESS,0xSECOND_ADDRESS

# Etherscan API key (free at https://etherscan.io/myapikey)
ETHERSCAN_API_KEY=YOUR_API_KEY

# Alchemy API key (free at https://dashboard.alchemy.com)
ALCHEMY_API_KEY=YOUR_API_KEY
```

## 3. Database

```bash
php bin/console doctrine:migrations:migrate
```

## 4. Seed chains

```bash
php bin/console app:seed-chains
```

Supported chains: Ethereum, Arbitrum, Base, Optimism, Polygon, BNB Chain, Unichain, Sonic.

## 5. Sync transactions

```bash
# All chains
php bin/console app:sync-gas

# A specific chain
php bin/console app:sync-gas --chain=mainnet
```

## 6. Fetch USD prices

```bash
php bin/console app:fetch-prices
```

## 7. Start the web interface

```bash
php -S localhost:8000 -t public/
```

Open http://localhost:8000.

## Updating

```bash
git pull
composer install
php bin/console doctrine:migrations:migrate
php bin/console app:sync-gas
php bin/console app:fetch-prices
```

## Chains and APIs

| Chain     | Chain ID | API          |
|-----------|----------|--------------|
| Ethereum  | 1        | Etherscan V2 |
| Arbitrum  | 42161    | Etherscan V2 |
| Polygon   | 137      | Etherscan V2 |
| Unichain  | 130      | Etherscan V2 |
| Sonic     | 146      | Etherscan V2 |
| Base      | 8453     | Alchemy      |
| Optimism  | 10       | Alchemy      |
| BNB Chain | 56       | Alchemy      |
