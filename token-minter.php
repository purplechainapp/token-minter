<?php
/**
 * Plugin Name: Token Minter
 * Plugin URI: https://purplechain.app
 * Description: Create ERC-20 tokens on 20+ EVM chains (Ethereum, BNB, Polygon, Arbitrum, Avalanche, Optimism, Base, zkSync, etc.) directly from WordPress. Includes MetaMask integration and shortcode [token_minter].
 * Version: 1.0.0
 * Author: PurpleChain
 * Author URI: https://purplechain.app
 * Text Domain: token-minter
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 6.8
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined("ABSPATH")) {
    exit();
}

class Token_Minter_Plugin
{
    const OPTION_GROUP = "token_minter_opts";
    const OPTION_NAME = "token_minter_options";
    const VERSION = "1.0.0";

    const FIXED_BACKEND_BASE_URL = "https://purplechain.app/api"; // Purplechain backend is needed for token deployments!
    const FIXED_VENDOR_RECEIVER = "0xD562209a647E099e7Df5895FF91DD7E4B155E817"; // if you change this the token creation will fail!

    public function __construct()
    {
        add_action("plugins_loaded", [$this, "load_textdomain"]);

        // Activation: create table + defaults
        register_activation_hook(__FILE__, [__CLASS__, "activate"]);

        add_action("admin_menu", [$this, "admin_menu"]);
        add_action("admin_init", [$this, "register_settings"]);
        add_shortcode("token_minter", [$this, "render_shortcode"]);
        add_action("wp_enqueue_scripts", [$this, "register_assets"]);

        // REST: ingest token creations from frontend
        add_action("rest_api_init", [$this, "register_rest_routes"]);
    }

    /** i18n */
    public function load_textdomain()
    {
        load_plugin_textdomain(
            "token-minter",
            false,
            dirname(plugin_basename(__FILE__)) . "/languages"
        );
    }

    /** DB table name */
    private static function table_name()
    {
        global $wpdb;
        return $wpdb->prefix . "token_minter_tokens";
    }

    /** On activate: create table + ensure ingest key default */
    public static function activate()
    {
        global $wpdb;
        $table = self::table_name();

        require_once ABSPATH . "wp-admin/includes/upgrade.php";
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            chain_id BIGINT UNSIGNED NOT NULL,
            chain_key VARCHAR(64) DEFAULT '' ,
            chain_name VARCHAR(64) DEFAULT '' ,
            token_address VARCHAR(64) NOT NULL,
            creator_wallet VARCHAR(64) NOT NULL,
            tx_hash VARCHAR(100) DEFAULT NULL,
            name VARCHAR(128) DEFAULT '' ,
            symbol VARCHAR(64) DEFAULT '' ,
            decimals TINYINT UNSIGNED DEFAULT 18,
            supply DECIMAL(40,0) DEFAULT 0,
            burnable TINYINT(1) DEFAULT 0,
            mintable TINYINT(1) DEFAULT 0,
            pausable TINYINT(1) DEFAULT 0,
            burn_enabled TINYINT(1) DEFAULT 0,
            dev_enabled TINYINT(1) DEFAULT 0,
            burn_fee_pct TINYINT UNSIGNED DEFAULT 0,
            dev_fee_pct TINYINT UNSIGNED DEFAULT 0,
            vendor_fee DECIMAL(36,18) DEFAULT 0,
            site_fee DECIMAL(36,18) DEFAULT 0,
            total_fee DECIMAL(36,18) DEFAULT 0,
            explorer_url TEXT,
            PRIMARY KEY (id),
            KEY idx_addr (token_address),
            KEY idx_creator (creator_wallet),
            KEY idx_chain (chain_id),
            KEY idx_created (created_at)
        ) $charset_collate;";

        dbDelta($sql);

        // Ensure options exist
        $opts = get_option(self::OPTION_NAME, []);
        if (empty($opts["ingest_key"])) {
            // Random key used to authorize REST ingestion from the public frontend
            $opts["ingest_key"] = wp_generate_uuid4();
        }
        if (!isset($opts["show_fee_breakdown"])) {
            $opts["show_fee_breakdown"] = 0; // default: hide "(vendor: x, site: x)"
        }
        if (!isset($opts["site_chain_fees"])) {
            // will be filled by default_options() on next get_options()
        }
        update_option(self::OPTION_NAME, $opts);
    }

    /** Supported chains DO NOT CHANGE */
    private function supported_chains()
    {
        // id => [name, chainKey, explorerBase]
        return [
            33139 => ["ApeChain", "APECHAIN", "https://apescan.io"],
            43114 => ["Avalanche", "AVALANCHE", "https://snowtrace.io"],
            199 => ["BitTorrent", "BITTORRENT", "https://bttcscan.com"],
            81457 => ["Blast", "BLAST", "https://blastscan.io"],
            56 => ["BNB Chain", "BNB", "https://bscscan.com"],
            42220 => ["Celo", "CELO", "https://celoscan.io"],
            25 => ["Cronos", "CRONOS", "https://cronoscan.com"],
            1 => ["Ethereum", "ETHEREUM", "https://etherscan.io"],
            42161 => ["Arbitrum One", "ARBITRUM", "https://arbiscan.io"],
            8453 => ["Base", "BASE", "https://basescan.org"],
            59144 => ["Linea", "LINEA", "https://lineascan.build"],
            130 => ["Unichain", "UNICHAIN", "https://uniscan.xyz"],
            480 => ["World Chain", "WORLDCHAIN", "https://worldscan.org"],
            324 => ["zkSync Era", "ZKSYNC", "https://explorer.zksync.io"],
            10 => ["Optimism", "OPTIMISM", "https://optimistic.etherscan.io"],
            100 => ["Gnosis", "GNOSIS", "https://gnosisscan.io"],
            5000 => ["Mantle", "MANTLE", "https://mantlescan.xyz"],
            1285 => ["Moonriver", "MOONRIVER", "https://moonriver.moonscan.io"],
            137 => ["Polygon", "POLYGON", "https://polygonscan.com"],
            146 => ["Sonic", "SONIC", "https://sonicscan.org"],
        ];
    }

    /** Default per-chain site fees; enable ETH & BNB by default */
    private function default_site_chain_fees()
    {
        $fees = [];
        foreach ($this->supported_chains() as $id => $info) {
            $fees[$id] = [
                "enabled" => in_array($id, [1, 56], true), // enable Ethereum & BNB by default
                "base" => 0,
                "mintable" => 0,
                "pausable" => 0,
                "burnable" => 0,
                "burnPct" => 0,
                "devPct" => 0,
            ];
        }
        return $fees;
    }

    public function default_options()
    {
        return [
            "site_collector_wallet" => "",
            "site_chain_fees" => $this->default_site_chain_fees(),
            "show_fee_breakdown" => 0,
            "ingest_key" => "", // generated on activate
        ];
    }

    public function get_options()
    {
        $opts = get_option(self::OPTION_NAME, []);
        $opts = wp_parse_args($opts, $this->default_options());

        $defaults = $this->default_site_chain_fees();
        foreach ($defaults as $chainId => $row) {
            if (!isset($opts["site_chain_fees"][$chainId])) {
                $opts["site_chain_fees"][$chainId] = $row;
            } else {
                $opts["site_chain_fees"][$chainId] = wp_parse_args(
                    $opts["site_chain_fees"][$chainId],
                    $row
                );
            }
        }
        // Ensure an ingest key is present even before the first save
        if (empty($opts["ingest_key"])) {
            $opts["ingest_key"] = wp_generate_uuid4();
            update_option(self::OPTION_NAME, $opts);
        }

        // Safety: if nothing ends up enabled (e.g., due to a save that posted no site_chain_fees),
        // fall back to defaults (enable ETH + BNB) and persist that immediately.
        $anyEnabled = false;
        foreach ($opts["site_chain_fees"] as $r) {
            if (!empty($r["enabled"])) {
                $anyEnabled = true;
                break;
            }
        }
        if (!$anyEnabled) {
            if (isset($opts["site_chain_fees"][1])) {
                $opts["site_chain_fees"][1]["enabled"] = 1;
            }
            if (isset($opts["site_chain_fees"][56])) {
                $opts["site_chain_fees"][56]["enabled"] = 1;
            }
            update_option(self::OPTION_NAME, $opts);
        }

        return $opts;
    }

    /** Admin menu (top-level, not under Settings) */
    public function admin_menu()
    {
        add_menu_page(
            __("Token Minter", "token-minter"),
            __("Token Minter", "token-minter"),
            "manage_options",
            "token-minter",
            [$this, "settings_page"],
            "dashicons-money",
            58
        );

        add_submenu_page(
            "token-minter",
            __("Settings", "token-minter"),
            __("Settings", "token-minter"),
            "manage_options",
            "token-minter",
            [$this, "settings_page"]
        );
    }

    /** Settings */
    public function register_settings()
    {
        register_setting(self::OPTION_GROUP, self::OPTION_NAME, [
            "sanitize_callback" => [$this, "sanitize_options"],
        ]);

        add_settings_section(
            "tm_main",
            __("General", "token-minter"),
            function () {
                echo "<p>" .
                    esc_html__(
                        "Enable the networks you want and set your own site fees (paid to your Fee Collector wallet).",
                        "token-minter"
                    ) .
                    "</p>";
            },
            "token-minter"
        );

        // Fee collector wallet (site owner)
        add_settings_field(
            "site_collector_wallet",
            __("Fee Collector Wallet (your EVM address)", "token-minter"),
            function () {
                $opts = $this->get_options();
                printf(
                    '<input type="text" class="regular-text" name="%1$s[%2$s]" value="%3$s" placeholder="0x..." />',
                    esc_attr(self::OPTION_NAME),
                    esc_attr("site_collector_wallet"),
                    esc_attr($opts["site_collector_wallet"] ?? "")
                );
            },
            "token-minter",
            "tm_main"
        );

        // Toggle: show/hide vendor+site fee breakdown text
        add_settings_field(
            "show_fee_breakdown",
            __('Show fee breakdown "(vendor: x, site: x)"', "token-minter"),
            function () {
                $opts = $this->get_options();
                $checked = !empty($opts["show_fee_breakdown"]);
                printf(
                    '<label><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s /> %4$s</label>',
                    esc_attr(self::OPTION_NAME),
                    esc_attr("show_fee_breakdown"),
                    checked($checked, true, false),
                    esc_html__(
                        "If unchecked, users will only see the total fee.",
                        "token-minter"
                    )
                );
            },
            "token-minter",
            "tm_main"
        );

        // Ingest key (display only)
        add_settings_field(
            "ingest_key",
            __("Ingest API Key", "token-minter"),
            function () {
                $opts = $this->get_options();
                $key = $opts["ingest_key"] ?? "";
                echo '<p class="description" style="max-width:720px;">' .
                    esc_html__(
                        "This key authorizes the public frontend to save created tokens into your WordPress database via the plugin REST endpoint. Keep it secret. Regenerate by deactivating/activating the plugin if needed.",
                        "token-minter"
                    ) .
                    "</p>";
                printf(
                    '<input type="text" class="regular-text code" readonly value="%s" />',
                    esc_attr($key)
                );
            },
            "token-minter",
            "tm_main"
        );

        // Per-chain enable toggle + fees accordion
        add_settings_field(
            "site_chain_fees",
            __("Networks & Your Fees", "token-minter"),
            function () {
                $opts = $this->get_options();
                $chains = $this->supported_chains();
                $rows = $opts["site_chain_fees"];

                echo '<style>
        .tm-toggle{position:relative;display:inline-block;width:44px;height:24px;vertical-align:middle}
        .tm-toggle input{display:none}
        .tm-toggle .tm-slider{position:absolute;cursor:pointer;top:0;left:0;right:0;bottom:0;background:#cbd5df;border-radius:999px;transition:.2s}
        .tm-toggle .tm-slider:before{content:"";position:absolute;height:18px;width:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.2s;box-shadow:0 1px 2px rgba(0,0,0,.25)}
        .tm-toggle input:checked + .tm-slider{background:#2271b1}
        .tm-toggle input:checked + .tm-slider:before{transform:translateX(20px)}
        .tm-acc{max-width:1100px}
        .tm-item{border:1px solid #dcdcde;border-radius:10px;background:#fff;margin:12px 0;overflow:hidden}
        .tm-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;cursor:pointer;background:#f6f7f7}
        .tm-head .tm-title{display:flex;align-items:center;gap:8px}
        .tm-caret{width:0;height:0;border-left:6px solid transparent;border-right:6px solid transparent;border-top:8px solid #50575e;transition:transform .2s}
        .tm-item.open .tm-caret{transform:rotate(180deg)}
        .tm-panel{display:none;padding:14px 16px;background:#fbfbfb;border-top:1px solid #e2e4e7}
        .tm-item.open .tm-panel{display:block}
        .tm-grid{display:grid;grid-template-columns:repeat(5, minmax(120px, 1fr));gap:10px}
        .tm-grid .tm-field label{display:block;font-weight:600;margin-bottom:4px}
        .tm-grid .tm-field input{width:100%}
        .tm-muted{color:#646970}
        </style>';

                echo '<div class="tm-acc">';
                foreach ($chains as $id => [$name, $ck]) {
                    $row = $rows[$id] ?? [
                        "enabled" => false,
                        "base" => 0, // 👈 NEW default
                        "mintable" => 0,
                        "pausable" => 0,
                        "burnable" => 0,
                        "burnPct" => 0,
                        "devPct" => 0,
                    ];
                    $enabled = !empty($row["enabled"]);
                    $open =
                        $enabled ||
                        (float) $row["base"] ||
                        (float) $row["mintable"] ||
                        (float) $row["pausable"] ||
                        (float) $row["burnable"] ||
                        (float) $row["burnPct"] ||
                        (float) $row["devPct"]
                            ? " open"
                            : "";
                    $rowId = (int) $id;

                    echo '<div class="tm-item' .
                        esc_attr($open) .
                        '" data-id="' .
                        esc_attr($rowId) .
                        '">';
                    echo '<div class="tm-head" data-acc-toggle>
                    <div class="tm-title">
                        <strong>' .
                        esc_html($name) .
                        '</strong>
                        <code class="tm-muted">(ID ' .
                        $rowId .
                        ')</code>
                    </div>
                    <div style="display:flex;align-items:center;gap:12px">
                        <label class="tm-toggle" title="' .
                        esc_attr__("Enable this network", "token-minter") .
                        '">
                            <input type="checkbox" class="tm-enable" name="' .
                        esc_attr(self::OPTION_NAME) .
                        "[site_chain_fees][" .
                        $rowId .
                        '][enabled]" value="1" ' .
                        checked($enabled, true, false) .
                        ' />
                            <span class="tm-slider"></span>
                        </label>
                        <span class="tm-caret" aria-hidden="true"></span>
                    </div>
                </div>';

                    echo '<div class="tm-panel">
                    <p class="tm-muted" style="margin:0 0 10px">' .
                        esc_html__(
                            "Set fees in the native coin. Leave 0 to charge nothing. Inputs are disabled when the network is not enabled.",
                            "token-minter"
                        ) .
                        '</p>
                <div class="tm-grid">
                    <div class="tm-field">
                      <label>' .
                        esc_html__("Base Fee", "token-minter") .
                        '</label>
                      <input type="number" step="any" class="tm-fee" name="' .
                        esc_attr(self::OPTION_NAME) .
                        "[site_chain_fees][" .
                        $rowId .
                        '][base]" value="' .
                        esc_attr($row["base"]) .
                        '">
                    </div>
                    <div class="tm-field">
                      <label>' .
                        esc_html__("Mintable Fee", "token-minter") .
                        '</label>
                      <input type="number" step="any" class="tm-fee" name="' .
                        esc_attr(self::OPTION_NAME) .
                        "[site_chain_fees][" .
                        $rowId .
                        '][mintable]" value="' .
                        esc_attr($row["mintable"]) .
                        '">
                    </div>
                    <div class="tm-field">
                      <label>' .
                        esc_html__("Pausable Fee", "token-minter") .
                        '</label>
                      <input type="number" step="any" class="tm-fee" name="' .
                        esc_attr(self::OPTION_NAME) .
                        "[site_chain_fees][" .
                        $rowId .
                        '][pausable]" value="' .
                        esc_attr($row["pausable"]) .
                        '">
                    </div>
                    <div class="tm-field">
                      <label>' .
                        esc_html__("Burnable Fee", "token-minter") .
                        '</label>
                      <input type="number" step="any" class="tm-fee" name="' .
                        esc_attr(self::OPTION_NAME) .
                        "[site_chain_fees][" .
                        $rowId .
                        '][burnable]" value="' .
                        esc_attr($row["burnable"]) .
                        '">
                    </div>
                    <div class="tm-field">
                      <label>' .
                        esc_html__("% Burn Fee", "token-minter") .
                        '</label>
                      <input type="number" step="any" class="tm-fee" name="' .
                        esc_attr(self::OPTION_NAME) .
                        "[site_chain_fees][" .
                        $rowId .
                        '][burnPct]" value="' .
                        esc_attr($row["burnPct"]) .
                        '">
                    </div>
                    <div class="tm-field">
                      <label>' .
                        esc_html__("% Dev Fee", "token-minter") .
                        '</label>
                      <input type="number" step="any" class="tm-fee" name="' .
                        esc_attr(self::OPTION_NAME) .
                        "[site_chain_fees][" .
                        $rowId .
                        '][devPct]" value="' .
                        esc_attr($row["devPct"]) .
                        '">
                    </div>
                </div>
            </div>';
                    echo "</div>";
                }
                echo "</div>";

                echo '<script>
        (function(){
          document.querySelectorAll(".tm-item").forEach(function(item){
            var head = item.querySelector("[data-acc-toggle]");
            var enable = item.querySelector(".tm-enable");
            var fees = item.querySelectorAll(".tm-fee");
            function syncDisabled(){
              var on = !!(enable && enable.checked);
              fees.forEach(function(inp){ inp.disabled = !on; });
            }
            syncDisabled();
            head.addEventListener("click", function(e){
              if(e.target.closest(".tm-toggle")) return;
              item.classList.toggle("open");
            });
            head.setAttribute("tabindex","0");
            head.addEventListener("keydown", function(e){
              if(e.key === "Enter" || e.key === " "){ e.preventDefault(); item.classList.toggle("open"); }
            });
            enable && enable.addEventListener("change", syncDisabled);
          });
        })();
        </script>';

                echo '<p class="description">' .
                    esc_html__(
                        "Enable a network, then expand to set your site fees (paid to your Fee Collector wallet). “Base Fee” applies to every token creation; other fields apply only when the corresponding features are selected.",
                        "token-minter"
                    ) .
                    "</p>";
            },
            "token-minter",
            "tm_main"
        );
    }
    public function sanitize_options($input)
    {
        // Start from defaults
        $clean = $this->default_options();

        // Fee collector wallet
        if (isset($input["site_collector_wallet"])) {
            $clean["site_collector_wallet"] = sanitize_text_field(
                $input["site_collector_wallet"]
            );
        }

        // Checkbox: show_fee_breakdown
        $clean["show_fee_breakdown"] = !empty($input["show_fee_breakdown"])
            ? 1
            : 0;

        // Networks & fees
        $defaults = $this->default_site_chain_fees();
        $posted =
            isset($input["site_chain_fees"]) &&
            is_array($input["site_chain_fees"])
                ? $input["site_chain_fees"]
                : [];
        $merged = [];

        foreach ($defaults as $chainId => $row) {
            $r = isset($posted[$chainId]) ? (array) $posted[$chainId] : [];
            $merged[$chainId] = [
                "enabled" => !empty($r["enabled"]) ? 1 : 0,
                "base" => isset($r["base"]) ? (float) $r["base"] : 0, // 👈 NEW
                "mintable" => isset($r["mintable"])
                    ? (float) $r["mintable"]
                    : 0,
                "pausable" => isset($r["pausable"])
                    ? (float) $r["pausable"]
                    : 0,
                "burnable" => isset($r["burnable"])
                    ? (float) $r["burnable"]
                    : 0,
                "burnPct" => isset($r["burnPct"]) ? (float) $r["burnPct"] : 0,
                "devPct" => isset($r["devPct"]) ? (float) $r["devPct"] : 0,
            ];
        }
        $clean["site_chain_fees"] = $merged;

        // Ensure ingest key exists & isn't overwritten
        if (empty($input["ingest_key"]) && empty($clean["ingest_key"])) {
            $clean["ingest_key"] = wp_generate_uuid4();
        } else {
            $existing = get_option(self::OPTION_NAME);
            if (!empty($existing["ingest_key"])) {
                $clean["ingest_key"] = $existing["ingest_key"];
            } elseif (!empty($input["ingest_key"])) {
                $clean["ingest_key"] = sanitize_text_field(
                    $input["ingest_key"]
                );
            }
        }

        return $clean;
    }

    /** Vendor per-chain fees (backend required payment). DO NOT CHANGE */
    private function get_vendor_fees_map()
    {
        return [
            33139 => [
                "base" => 10,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 10,
                "devPct" => 10,
            ],
            43114 => [
                "base" => 0.2,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.2,
                "devPct" => 0.2,
            ],
            199 => [
                "base" => 8000000,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 8000000,
                "devPct" => 8000000,
            ],
            81457 => [
                "base" => 2000,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 2000,
                "devPct" => 2000,
            ],
            56 => [
                "base" => 0.005,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.005,
                "devPct" => 0.005,
            ],
            42220 => [
                "base" => 15,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 15,
                "devPct" => 15,
            ],
            25 => [
                "base" => 20,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 20,
                "devPct" => 20,
            ],
            1 => [
                "base" => 0.001,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.001,
                "devPct" => 0.001,
            ],
            42161 => [
                "base" => 0.001,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.001,
                "devPct" => 0.001,
            ],
            8453 => [
                "base" => 0.001,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.001,
                "devPct" => 0.001,
            ],
            59144 => [
                "base" => 0.001,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.001,
                "devPct" => 0.001,
            ],
            130 => [
                "base" => 0.001,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.001,
                "devPct" => 0.001,
            ],
            480 => [
                "base" => 0.001,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.001,
                "devPct" => 0.001,
            ],
            324 => [
                "base" => 0.001,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.001,
                "devPct" => 0.001,
            ],
            10 => [
                "base" => 0.001,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 0.001,
                "devPct" => 0.001,
            ],
            100 => [
                "base" => 5,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 5,
                "devPct" => 5,
            ],
            5000 => [
                "base" => 5,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 5,
                "devPct" => 5,
            ],
            1285 => [
                "base" => 1,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 1,
                "devPct" => 1,
            ],
            137 => [
                "base" => 20,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 20,
                "devPct" => 20,
            ],
            146 => [
                "base" => 15,
                "mintable" => 0,
                "burnable" => 0,
                "pausable" => 0,
                "burnPct" => 15,
                "devPct" => 15,
            ],
        ];
    }

    private function enabled_chain_ids($opts)
    {
        $ids = [];
        foreach ($opts["site_chain_fees"] as $id => $row) {
            if (!empty($row["enabled"])) {
                $ids[] = (string) $id;
            }
        }
        return $ids;
    }

    /** Admin page */
    public function settings_page()
    {
        $opts = $this->get_options();
        $recent = $this->fetch_recent_tokens(10);
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__("Token Minter", "token-minter"); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields(self::OPTION_GROUP);
                do_settings_sections("token-minter");
                submit_button(__("Save Settings", "token-minter"));
                ?>
            </form>

            <p><strong><?php echo esc_html__(
                "Shortcode:",
                "token-minter"
            ); ?></strong> [token_minter]</p>
            <p style="max-width:780px;">
                <?php echo esc_html__(
                    'This is a paid service, there is no need for API key but your users will be charged some fees even if you don\'t, check: https://purplechain.app/fees',
                    "token-minter"
                ); ?>
            </p>

            <hr />

            <h2><?php echo esc_html__(
                "Recent Created Tokens",
                "token-minter"
            ); ?></h2>
            <?php if (empty($recent)): ?>
                <p><?php echo esc_html__(
                    "No tokens have been created yet.",
                    "token-minter"
                ); ?></p>
            <?php else: ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e(
                                "Date",
                                "token-minter"
                            ); ?></th>
                            <th><?php esc_html_e(
                                "Chain",
                                "token-minter"
                            ); ?></th>
                            <th><?php esc_html_e(
                                "Token",
                                "token-minter"
                            ); ?></th>
                            <th><?php esc_html_e(
                                "Name",
                                "token-minter"
                            ); ?></th>
                            <th><?php esc_html_e(
                                "Symbol",
                                "token-minter"
                            ); ?></th>
                            <th><?php esc_html_e(
                                "Creator",
                                "token-minter"
                            ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recent as $row):

                        $addr = esc_html($row->token_address);
                        $expl = !empty($row->explorer_url)
                            ? esc_url($row->explorer_url)
                            : "";
                        $chain = esc_html(
                            trim(
                                ($row->chain_name ?: "") .
                                    " (" .
                                    $row->chain_id .
                                    ")"
                            )
                        );
                        $creator = esc_html($row->creator_wallet);
                        $date = esc_html(
                            get_date_from_gmt(
                                gmdate(
                                    "Y-m-d H:i:s",
                                    strtotime($row->created_at)
                                ),
                                "Y-m-d H:i"
                            )
                        );
                        ?>
                        <tr>
                            <td><?php echo $date; ?></td>
                            <td><?php echo $chain; ?></td>
                            <td>
                                <?php if ($expl): ?>
                                    <a href="<?php echo $expl; ?>" target="_blank" rel="noopener"><?php echo $addr; ?></a>
                                <?php else: ?>
                                    <?php echo $addr; ?>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html($row->name); ?></td>
                            <td><?php echo esc_html($row->symbol); ?></td>
                            <td><code><?php echo $creator; ?></code></td>
                        </tr>
                    <?php
                    endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    private function fetch_recent_tokens($limit = 10)
    {
        global $wpdb;
        $table = self::table_name();
        $limit = max(1, absint($limit));
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d",
                $limit
            )
        );
    }

    /** Frontend assets */
    public function register_assets()
    {
        wp_register_script(
            "ethers",
            plugin_dir_url(__FILE__) . "assets/js/ethers-6.13.2.umd.min.js",
            [],
            "6.13.2",
            true
        );

        wp_register_script(
            "token-minter-js",
            plugins_url("assets/js/token-minter.js", __FILE__),
            ["ethers"],
            self::VERSION,
            true
        );

        wp_register_style(
            "token-minter-css",
            plugins_url("assets/css/token-minter.css", __FILE__),
            [],
            self::VERSION
        );
    }

    /** Shortcode render */
    public function render_shortcode($atts)
    {
        wp_enqueue_script("ethers");
        wp_enqueue_script("token-minter-js");
        wp_enqueue_style("token-minter-css");

        $opts = $this->get_options();
        $enabledIds = $this->enabled_chain_ids($opts);
        if (empty($enabledIds)) {
            // Fallback to sane defaults if DB has none enabled for any reason
            foreach ([1, 56] as $cid) {
                if (isset($opts["site_chain_fees"][$cid])) {
                    $enabledIds[] = (string) $cid;
                }
            }
        }

        $siteFees = [];
        foreach ($opts["site_chain_fees"] as $id => $row) {
            $siteFees[(int) $id] = [
                "base" => (float) $row["base"],
                "mintable" => (float) $row["mintable"],
                "pausable" => (float) $row["pausable"],
                "burnable" => (float) $row["burnable"],
                "burnPct" => (float) $row["burnPct"],
                "devPct" => (float) $row["devPct"],
            ];
        }

        wp_localize_script("token-minter-js", "TOKEN_MINTER_I18N", [
            "connect_wallet" => __("Connect Wallet", "token-minter"),
            "create_token" => __("Create Token", "token-minter"),
            "create_on_chain" => __("Create a token on %s", "token-minter"),
            "switch_network" => __(
                "Switch to a supported network",
                "token-minter"
            ),
            "missing_info" => __(
                "Token name and symbol are required before deployment.",
                "token-minter"
            ),
            "no_wallet" => __(
                "MetaMask not detected. Please install or enable it.",
                "token-minter"
            ),
            "wrong_network" => __(
                "Wrong Network. Please switch to a supported network.",
                "token-minter"
            ),
            "fee_limit" => __(
                "Burn + Dev fee cannot exceed 10%.",
                "token-minter"
            ),
            "config_error" => __(
                "Configuration error. Check wallets in settings.",
                "token-minter"
            ),
            "tx_cancelled" => __(
                "Transaction cancelled in wallet.",
                "token-minter"
            ),
            "payment_failed" => __(
                "Payment failed. Check balance and try again.",
                "token-minter"
            ),
            "deploy_failed" => __(
                "Deployment failed. Please try again.",
                "token-minter"
            ),
            "save_failed" => __(
                "Token deployed but could not be saved. Contact support.",
                "token-minter"
            ),
            "deployed" => __("Token Successfully Deployed", "token-minter"),
            "name_label" => __("Token Name", "token-minter"),
            "symbol_label" => __("Symbol", "token-minter"),
            "supply_label" => __("Supply", "token-minter"),
            "decimals_label" => __("Decimals", "token-minter"),
            "burnable_label" => __("Burnable", "token-minter"),
            "mintable_label" => __("Mintable", "token-minter"),
            "pausable_label" => __("Pausable", "token-minter"),
            "pct_burn_label" => __("% Burn Fee", "token-minter"),
            "pct_dev_label" => __("% Dev Wallet Fee", "token-minter"),
            "processing" => __("Processing...", "token-minter"),
            "free" => __("FREE", "token-minter"),
            "supported_networks" => __("Supported networks:", "token-minter"),
            "no_networks" => __(
                "No networks enabled in settings",
                "token-minter"
            ),
            "unsupported" => __("Unsupported network", "token-minter"),
            "connected" => __("Connected", "token-minter"),
            "not_connected" => __("Wallet not connected", "token-minter"),
        ]);

        wp_localize_script("token-minter-js", "TOKEN_MINTER_CONFIG", [
            "backendBaseUrl" => esc_url_raw(self::FIXED_BACKEND_BASE_URL),
            "receiverWallet" => self::FIXED_VENDOR_RECEIVER,
            "siteCollectorWallet" => $opts["site_collector_wallet"],
            "allowedChainIds" => $enabledIds,
            "vendorFees" => $this->get_vendor_fees_map(),
            "siteFees" => $siteFees,
            "showFeeBreakdown" => !empty($opts["show_fee_breakdown"]),
            // WP ingest endpoint + key (publicly callable, authorized by key)
            "ingestUrl" => esc_url_raw(rest_url("token-minter/v1/tokens")),
            "ingestKey" => $opts["ingest_key"],
        ]);

        ob_start();
        ?>
        <div class="token-minter" dir="<?php echo is_rtl() ? "rtl" : "ltr"; ?>">
    <div class="tm-row">
        <label>
            <?php echo esc_html__("Token Name", "token-minter"); ?>
            <span class="dashicons dashicons-info"
                  title="<?php echo esc_attr__(
                      "Full name of your token (e.g. Bitcoin).",
                      "token-minter"
                  ); ?>"></span>
        </label>
        <input type="text" class="tm-input" data-field="name" placeholder="e.g. Bitcoin" />
    </div>
    <div class="tm-row">
        <label>
            <?php echo esc_html__("Symbol", "token-minter"); ?>
            <span class="dashicons dashicons-info"
                  title="<?php echo esc_attr__(
                      "Ticker or short symbol (e.g. BTC).",
                      "token-minter"
                  ); ?>"></span>
        </label>
        <input type="text" class="tm-input" data-field="symbol" placeholder="e.g. BTC" />
    </div>

    <div class="tm-grid">
        <div>
            <label>
                <?php echo esc_html__("Supply", "token-minter"); ?>
                <span class="dashicons dashicons-info"
                      title="<?php echo esc_attr__(
                          "Initial total supply of tokens.",
                          "token-minter"
                      ); ?>"></span>
            </label>
            <input type="number" class="tm-input" data-field="supply" value="21000000" min="1" step="1000000" inputmode="numeric" />
        </div>
        <div>
            <label>
                <?php echo esc_html__("Decimals", "token-minter"); ?>
                <span class="dashicons dashicons-info"
                      title="<?php echo esc_attr__(
                          "Number of decimal places (commonly 18).",
                          "token-minter"
                      ); ?>"></span>
            </label>
            <input type="number" class="tm-input" data-field="decimals" value="18" min="1" max="18" />
        </div>
    </div>

    <div class="tm-switch">
        <label>
            <input type="checkbox" data-field="burnable" />
            <?php echo esc_html__("Burnable", "token-minter"); ?>
            <span class="dashicons dashicons-info"
                  title="<?php echo esc_attr__(
                      "Allow holders to destroy their tokens permanently.",
                      "token-minter"
                  ); ?>"></span>
        </label>
    </div>
    <div class="tm-switch">
        <label>
            <input type="checkbox" data-field="mintable" />
            <?php echo esc_html__("Mintable", "token-minter"); ?>
            <span class="dashicons dashicons-info"
                  title="<?php echo esc_attr__(
                      "Owner can mint new tokens after deployment.",
                      "token-minter"
                  ); ?>"></span>
        </label>
    </div>
    <div class="tm-switch">
        <label>
            <input type="checkbox" data-field="pausable" />
            <?php echo esc_html__("Pausable", "token-minter"); ?>
            <span class="dashicons dashicons-info"
                  title="<?php echo esc_attr__(
                      "Owner can pause all token transfers.",
                      "token-minter"
                  ); ?>"></span>
        </label>
    </div>

    <div class="tm-switch tm-stack">
      <label>
        <input type="checkbox" data-field="burnEnabled"
               onchange="this.closest('.tm-switch').classList.toggle('show-input', this.checked)" />
        <?php echo esc_html__("% Burn Fee", "token-minter"); ?>
        <span class="dashicons dashicons-info"
              title="<?php echo esc_attr__(
                  "Take a small percentage of each transfer and burn it (Uniswap v2 based).",
                  "token-minter"
              ); ?>"></span>
      </label>
      <input type="number" class="tm-input narrow" data-field="burnFee" value="1" min="0" max="5" />
    </div>

    <div class="tm-switch tm-stack">
      <label>
        <input type="checkbox" data-field="devEnabled"
               onchange="this.closest('.tm-switch').classList.toggle('show-input', this.checked)" />
        <?php echo esc_html__("% Dev Wallet Fee", "token-minter"); ?>
        <span class="dashicons dashicons-info"
              title="<?php echo esc_attr__(
                  "Take a small percentage of each transfer to a dev wallet (Uniswap v2 based).",
                  "token-minter"
              ); ?>"></span>
      </label>
      <input type="number" class="tm-input narrow" data-field="devFee" value="1" min="0" max="5" />
    </div>

    <div class="tm-actions">
        <button class="button button-primary tm-btn" data-action="connect"></button>
        <span class="tm-fee"></span>
    </div>

    <div class="tm-supported"></div>
<div class="tm-connected"></div>

<div class="tm-status" aria-live="polite"></div>

</div>
        <?php return ob_get_clean();
    }

    /** REST route to ingest token creations into WP DB (authorized by header X-TM-Key) */
    public function register_rest_routes()
    {
        register_rest_route("token-minter/v1", "/tokens", [
            "methods" => "POST",
            "callback" => [$this, "rest_ingest_token"],
            "permission_callback" => "__return_true", // authorization handled by key
            "args" => [
                "chain_id" => ["required" => true],
                "token_address" => ["required" => true],
                "creator_wallet" => ["required" => true],
            ],
        ]);
    }

    public function rest_ingest_token(\WP_REST_Request $req)
    {
        $opts = $this->get_options();
        $given = $req->get_header("x-tm-key");
        if (
            !$given ||
            !$opts["ingest_key"] ||
            !hash_equals($opts["ingest_key"], $given)
        ) {
            return new \WP_REST_Response(["error" => "Unauthorized"], 401);
        }

        $data = [
            "chain_id" => absint($req["chain_id"]),
            "chain_key" => sanitize_text_field($req["chain_key"] ?? ""),
            "chain_name" => sanitize_text_field($req["chain_name"] ?? ""),
            "token_address" => sanitize_text_field($req["token_address"]),
            "creator_wallet" => sanitize_text_field($req["creator_wallet"]),
            "tx_hash" => sanitize_text_field($req["tx_hash"] ?? ""),
            "name" => sanitize_text_field($req["name"] ?? ""),
            "symbol" => sanitize_text_field($req["symbol"] ?? ""),
            "decimals" => isset($req["decimals"])
                ? max(1, min(18, intval($req["decimals"])))
                : 18,
            "supply" => preg_replace("/\D/", "", strval($req["supply"] ?? "0")),
            "burnable" => !empty($req["burnable"]) ? 1 : 0,
            "mintable" => !empty($req["mintable"]) ? 1 : 0,
            "pausable" => !empty($req["pausable"]) ? 1 : 0,
            "burn_enabled" => !empty($req["burn_enabled"]) ? 1 : 0,
            "dev_enabled" => !empty($req["dev_enabled"]) ? 1 : 0,
            "burn_fee_pct" => isset($req["burn_fee_pct"])
                ? max(0, min(100, intval($req["burn_fee_pct"])))
                : 0,
            "dev_fee_pct" => isset($req["dev_fee_pct"])
                ? max(0, min(100, intval($req["dev_fee_pct"])))
                : 0,
            "vendor_fee" => floatval($req["vendor_fee"] ?? 0),
            "site_fee" => floatval($req["site_fee"] ?? 0),
            "total_fee" => floatval($req["total_fee"] ?? 0),
            "explorer_url" => esc_url_raw($req["explorer_url"] ?? ""),
        ];

        if (
            !$data["chain_id"] ||
            empty($data["token_address"]) ||
            empty($data["creator_wallet"])
        ) {
            return new \WP_REST_Response(
                ["error" => "Missing required fields"],
                400
            );
        }

        global $wpdb;
        $table = self::table_name();
        $ok = $wpdb->insert($table, $data, [
            "%d",
            "%s",
            "%s",
            "%s",
            "%s",
            "%s",
            "%s",
            "%s",
            "%d",
            "%s",
            "%d",
            "%d",
            "%d",
            "%d",
            "%d",
            "%d",
            "%d",
            "%f",
            "%f",
            "%f",
            "%s",
        ]);

        if (!$ok) {
            return new \WP_REST_Response(["error" => "DB insert failed"], 500);
        }

        return new \WP_REST_Response(
            ["success" => true, "id" => $wpdb->insert_id],
            201
        );
    }
}

new Token_Minter_Plugin();
