# Token Minter

**Contributors:** PurpleChain  
**Tags:** blockchain, evm, token, erc20, crypto, metamask, defi, web3  
**Requires at least:** 6.0  
**Tested up to:** 6.8  
**Stable tag:** 1.0.0  
**License:** GPLv2 or later  
**License URI:** https://www.gnu.org/licenses/gpl-2.0.html  

Create your own ERC-20 tokens directly from WordPress. Supports 20+ EVM blockchains (Ethereum, BNB, Polygon, Arbitrum, Avalanche, Optimism, Base, zkSync, Linea, Cronos, Celo, Blast, ApeChain, World Chain, etc.).  
Includes MetaMask integration, automatic fee handling, and full translation support.  
⚠️ **Note:** Deployments require vendor fees (see [purplechain.app/fees](https://purplechain.app/fees)) in addition to any site-specific fees set by the WordPress admin.

---

## ✨ Features

- **Multi-Chain Support**: 20+ popular EVM networks out-of-the-box.
- **MetaMask Integration**: Connect wallet → Switch network → Deploy token.
- **Fee System**:  
  - Fixed vendor fees (charged by PurpleChain).  
  - Optional site fees (set by the WordPress admin).  
  - See the full vendor fee schedule: [purplechain.app/fees](https://purplechain.app/fees).
- **Theme-Friendly**: Inherits styles from your WordPress theme.
- **RTL / LTR Support**: Works in any language direction.
- **Translation Ready**: `.po/.mo` files included (`languages/` folder).
- **External Service**: Uses PurpleChain’s backend API (`https://purplechain.app/api`) to build, compile, and deploy contracts.

---

## 📦 Installation

1. Upload the plugin folder `token-minter` to `/wp-content/plugins/`.
2. Activate **Token Minter** in **Plugins → Installed Plugins**.
3. Go to **Settings → Token Minter** to configure:
   - Backend Base URL (API endpoint)
   - Fee Receiver Wallet (your 0x address)
   - Allowed networks (chain IDs)
   - Default fees

---

## 🖥️ Usage

Add the shortcode anywhere you want the token creator to appear:

```text
[token_minter]
