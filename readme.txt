=== Token Minter ===
Contributors: PurpleChain
Tags: blockchain, evm, token, erc20, crypto, metamask, defi, web3, bnb, ethereum, polygon
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create ERC-20 tokens directly from WordPress with MetaMask. Supports 20+ blockchains.

== Description ==

Token Minter allows you to deploy ERC-20 tokens on multiple blockchains without leaving WordPress.

- **Multi-Chain Support**: 20+ EVM networks supported (Ethereum, BNB, Polygon, Arbitrum, Avalanche, Optimism, Base, zkSync, Linea, Cronos, Celo, Blast, ApeChain, World Chain, Sonic, and more).
- **MetaMask Integration**: Connect wallet, switch network, and deploy tokens directly on-chain.
- **Flexible Fees**: Base fee + add-ons (Mintable, Burnable, Pausable, % Burn, % Dev).
- **Theme Friendly**: Inherits your WordPress theme styles automatically.
- **RTL / LTR Support**: Works in both directions.
- **Translation Ready**: `.po` / `.mo` files included for localization.
- **External Service**: Uses PurpleChain’s backend API (https://purplechain.app/api) for contract compilation and deployment.

== Fees & External Service ==

This plugin requires access to PurpleChain’s backend service at https://purplechain.app/api 
to build, compile, and deploy ERC-20 tokens.  
Deployments always include a vendor fee (charged by PurpleChain) as well as any site fee 
configured by the WordPress admin.  

For the latest vendor fee schedule, see: https://purplechain.app/fees

== Installation ==

1. Upload the `token-minter` folder to `/wp-content/plugins/` or install via **Plugins → Add New**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Optional: configure your Fee Collector wallet under **Settings → Token Minter**.
4. Use the shortcode `[token_minter]` in any post or page.

== Usage ==

Place the shortcode where you want the token creator UI:

`[token_minter]`

### In Gutenberg
- Add a **Shortcode** block and paste `[token_minter]`.

### In Classic Editor
- Paste `[token_minter]` directly into the content editor.

### In Elementor / Divi / WPBakery
- Use the **Shortcode** widget and insert `[token_minter]`.

== Frequently Asked Questions ==

= Does it work without MetaMask? =
No, MetaMask (or a compatible injected EVM wallet) is required.

= Which chains are supported? =
By default: Apechain, Arbitrum, Avalanche, Base, Bittorrent, Blast, BNB, Celo, Cronos, Ethereum, Gnosis, Linea, Mantle, Moonriver, Optimism, Polygon, Sonic, Unichain, WorldChain and zkSync. You can change chain IDs in plugin settings.

= Can I customize fees per network? =
Yes. Each network has a fixed vendor fee (charged by PurpleChain) plus an optional site fee (set by the WordPress admin). You can configure your own site fees per chain in the plugin settings, but vendor fees always apply.

= How do I translate it? =
Use Poedit or WP-CLI to generate `.po` / `.mo` files and place them in `wp-content/plugins/token-minter/languages/`.

= Are there any fees? =
Yes. Every deployment requires a vendor fee (charged by PurpleChain) plus any optional site fee set by the WordPress admin. Vendor fees are listed at https://purplechain.app/fees.

= Does this plugin collect personal data? =
No. Token Minter does not collect or store personal data. Only blockchain transaction data you approve in MetaMask is sent through PurpleChain’s backend to compile and deploy contracts.

== Screenshots ==

1. Token minter settings.
2. Token creation form.

== Changelog ==

= 1.0.0 =
* Initial release with 20+ chains, MetaMask integration, shortcode `[token_minter]`, and translation support.

== Upgrade Notice ==

= 1.0.0 =
First stable release.

== License ==

This plugin is open-source software licensed under GPLv2 or later.

== Links ==

- Plugin Homepage: https://purplechain.app
- Author: https://purplechain.app
- Fee Schedule: https://purplechain.app/fees
