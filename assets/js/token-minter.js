(() => {
  const $ = (sel, ctx = document) => ctx.querySelector(sel);
  const $$ = (sel, ctx = document) => Array.from(ctx.querySelectorAll(sel));
  const I18N = window.TOKEN_MINTER_I18N || {};
  const CFG = window.TOKEN_MINTER_CONFIG || {};

  function apiPath(endpoint) {
    const base = String(CFG.backendBaseUrl || "").replace(/\/+$/, "");
    const needsApi = !/\/api$/i.test(base);
    const ep = String(endpoint || "").replace(/^\/+/, "");
    return `${base}${needsApi ? "/api" : ""}/${ep}`;
  }

  async function readJsonSafe(res) {
    const ct =
      (res.headers && res.headers.get && res.headers.get("content-type")) || "";
    if (!ct.includes("application/json")) {
      // Don't leak raw HTML/text back to users; just return a structured stub
      return { error: `Unexpected response (HTTP ${res.status})` };
    }
    return res.json();
  }

  async function safeFetch(url, opts) {
    try {
      const res = await fetch(url, opts);
      let data = null,
        errMsg = "";
      try {
        data = await readJsonSafe(res);
      } catch (e) {
        errMsg = e.message;
      }
      if (!res.ok) {
        const msg =
          (data && (data.error || data.message)) ||
          errMsg ||
          `HTTP ${res.status}`;
        throw new Error(msg);
      }
      return data;
    } catch (e) {
      if (e instanceof TypeError && /Failed to fetch/i.test(e.message)) {
        throw new Error(
          "Network error: request blocked or unreachable (CORS/SSL/base URL). Check Backend Base URL and API CORS."
        );
      }
      throw e;
    }
  }

  function toDecString(x) {
    if (typeof x === "number") return String(x);
    const s = String(x).trim().toLowerCase();
    if (s.startsWith("0x")) {
      const n = parseInt(s, 16);
      return Number.isFinite(n) ? String(n) : s;
    }
    const n = Number(s);
    return Number.isFinite(n) ? String(n) : s;
  }

  // Safer native-amount conversion for fee sends
  function toWeiStr(n) {
    return ethers.parseUnits(String(Number(n).toFixed(18)), 18);
  }

  function shortAddr(a) {
    if (!a) return "";
    const s = String(a);
    return s.length > 10 ? `${s.slice(0, 6)}…${s.slice(-4)}` : s;
  }

  // ------- Friendly errors + BigInt math -------
  function bn(n) {
    try {
      return BigInt(n);
    } catch {
      return 0n;
    }
  }
  function addBn(...args) {
    return args.reduce((a, b) => a + bn(b), 0n);
  }

  function friendlyError(err) {
    const m = String(
      err && (err.reason || err.shortMessage || err.message || err.code || err)
    ).toLowerCase();

    // Common wallet / ethers errors
    if (
      m.includes("action_rejected") ||
      m.includes("user rejected") ||
      m.includes("rejected by user")
    ) {
      return "Transaction cancelled in wallet.";
    }
    if (
      m.includes("insufficient funds") ||
      m.includes("underpriced") ||
      m.includes("fee too low")
    ) {
      return "Insufficient balance for fee + gas.";
    }
    if (m.includes("nonce") && m.includes("too low")) {
      return "Please retry — your wallet nonce was out of sync.";
    }
    if (
      m.includes("unpredictable gas") ||
      m.includes("estimategas") ||
      m.includes("missing revert data") ||
      m.includes("call_exception")
    ) {
      return "The network could not simulate this transaction. Ensure you have enough native coin for gas and try again.";
    }
    if (
      m.includes("network error") ||
      m.includes("failed to fetch") ||
      m.includes("timeout")
    ) {
      return "Network error — check your connection / RPC and try again.";
    }
    return "Something went wrong. Please try again.";
  }

  // ---------- Chains ----------
  const CHAINS = {
    33139: {
      name: "ApeChain",
      hex: "0x8163",
      explorer: "https://apescan.io",
      sym: "ETH",
      chainKey: "APECHAIN",
    },
    43114: {
      name: "Avalanche",
      hex: "0xA86A",
      explorer: "https://snowtrace.io",
      sym: "AVAX",
      chainKey: "AVALANCHE",
    },
    199: {
      name: "BitTorrent",
      hex: "0xC7",
      explorer: "https://bttcscan.com",
      sym: "BTT",
      chainKey: "BITTORRENT",
    },
    81457: {
      name: "Blast",
      hex: "0x13D1",
      explorer: "https://blastscan.io",
      sym: "ETH",
      chainKey: "BLAST",
    },
    56: {
      name: "BNB Chain",
      hex: "0x38",
      explorer: "https://bscscan.com",
      sym: "BNB",
      chainKey: "BNB",
    },
    42220: {
      name: "Celo",
      hex: "0xa4ec",
      explorer: "https://celoscan.io",
      sym: "CELO",
      chainKey: "CELO",
    },
    25: {
      name: "Cronos",
      hex: "0x19",
      explorer: "https://cronoscan.com",
      sym: "CRO",
      chainKey: "CRONOS",
    },
    1: {
      name: "Ethereum",
      hex: "0x1",
      explorer: "https://etherscan.io",
      sym: "ETH",
      chainKey: "ETHEREUM",
    },
    42161: {
      name: "Arbitrum One",
      hex: "0xA4B1",
      explorer: "https://arbiscan.io",
      sym: "ETH",
      chainKey: "ARBITRUM",
    },
    8453: {
      name: "Base",
      hex: "0x2105",
      explorer: "https://basescan.org",
      sym: "ETH",
      chainKey: "BASE",
    },
    59144: {
      name: "Linea",
      hex: "0xE708",
      explorer: "https://lineascan.build",
      sym: "ETH",
      chainKey: "LINEA",
    },
    130: {
      name: "Unichain",
      hex: "0x82",
      explorer: "https://uniscan.xyz",
      sym: "ETH",
      chainKey: "UNICHAIN",
    },
    480: {
      name: "World Chain",
      hex: "0x1E0",
      explorer: "https://worldscan.org",
      sym: "ETH",
      chainKey: "WORLDCHAIN",
    },
    324: {
      name: "zkSync Era",
      hex: "0x144",
      explorer: "https://era.zksync.network",
      sym: "ETH",
      chainKey: "ZKSYNC",
    },
    10: {
      name: "Optimism",
      hex: "0xA",
      explorer: "https://optimistic.etherscan.io",
      sym: "ETH",
      chainKey: "OPTIMISM",
    },
    100: {
      name: "Gnosis",
      hex: "0x64",
      explorer: "https://gnosisscan.io",
      sym: "xDAI",
      chainKey: "GNOSIS",
    },
    5000: {
      name: "Mantle",
      hex: "0x1388",
      explorer: "https://mantlescan.xyz",
      sym: "MNT",
      chainKey: "MANTLE",
    },
    1285: {
      name: "Moonriver",
      hex: "0x505",
      explorer: "https://moonriver.moonscan.io",
      sym: "MOVR",
      chainKey: "MOONRIVER",
    },
    137: {
      name: "Polygon",
      hex: "0x89",
      explorer: "https://polygonscan.com",
      sym: "MATIC",
      chainKey: "POLYGON",
    },
    146: {
      name: "Sonic",
      hex: "0x92",
      explorer: "https://sonicscan.org",
      sym: "S",
      chainKey: "SONIC",
    },
  };

  function vendorFeesFor(chainId) {
    const map = CFG.vendorFees || {};
    return (
      map[chainId] || {
        base: 0,
        mintable: 0,
        pausable: 0,
        burnable: 0,
        burnPct: 0,
        devPct: 0,
      }
    );
  }
  function siteFeesFor(chainId) {
    const map = CFG.siteFees || {};
    return (
      map[chainId] || {
        base: 0,
        mintable: 0,
        pausable: 0,
        burnable: 0,
        burnPct: 0,
        devPct: 0,
      }
    );
  }

  function calcVendorSubtotal(state, chainId) {
    const F = vendorFeesFor(chainId);
    let fee = Number(F.base || 0);
    if (state.burnable) fee += Number(F.burnable || 0);
    if (state.mintable) fee += Number(F.mintable || 0);
    if (state.pausable) fee += Number(F.pausable || 0);
    if (state.burnEnabled) fee += Number(F.burnPct || 0);
    if (state.devEnabled) fee += Number(F.devPct || 0);
    return Number(fee.toFixed(9));
  }
  function calcSiteSubtotal(state, chainId) {
    const F = siteFeesFor(chainId);
    let fee = Number(F.base || 0);
    if (state.burnable) fee += Number(F.burnable || 0);
    if (state.mintable) fee += Number(F.mintable || 0);
    if (state.pausable) fee += Number(F.pausable || 0);
    if (state.burnEnabled) fee += Number(F.burnPct || 0);
    if (state.devEnabled) fee += Number(F.devPct || 0);
    return Number(fee.toFixed(9));
  }

  function calcTotals(state, chainId) {
    const vendorSubtotal = calcVendorSubtotal(state, chainId);
    const siteSubtotal = calcSiteSubtotal(state, chainId);
    const total = vendorSubtotal + siteSubtotal;
    return { vendorSubtotal, siteSubtotal, total };
  }

  function isAllowedChain(chainIdDec) {
    const allowed = (CFG.allowedChainIds || []).map(toDecString);
    if (!allowed.length) return false;
    return allowed.includes(String(chainIdDec));
  }

  async function switchToSupportedNetwork() {
    if (!window.ethereum) return;
    const allowed = (CFG.allowedChainIds || []).map(toDecString);
    const targetIdStr = allowed[0] || "56";
    const target = CHAINS[Number(targetIdStr)];
    if (!target) return;
    try {
      await window.ethereum.request({
        method: "wallet_switchEthereumChain",
        params: [{ chainId: target.hex }],
      });
    } catch (err) {
      console.warn("Switch failed:", err);
    }
  }

  function setStatus(el, msg, type = "") {
    el.textContent = msg || "";
    el.className = "tm-status " + (type ? `tm-${type}` : "");
  }

  function getState(root) {
    return {
      name: $('[data-field="name"]', root).value.trim(),
      symbol: $('[data-field="symbol"]', root).value.trim(),
      supply: (() => {
        const el = $('[data-field="supply"]', root);
        el.min = "1";
        el.step = "1000000";
        let v = Number(el.value);
        if (!Number.isFinite(v)) v = 1;
        v = Math.floor(v);
        if (v < 1) v = 1;
        if (v >= 1_000_000) {
          v = Math.round(v / 1_000_000) * 1_000_000;
          if (v < 1_000_000) v = 1_000_000;
        }
        el.value = String(v);
        return v;
      })(),
      decimals: Math.max(
        1,
        Math.min(18, Number($('[data-field="decimals"]', root).value || 18))
      ),
      burnable: $('[data-field="burnable"]', root).checked,
      mintable: $('[data-field="mintable"]', root).checked,
      pausable: $('[data-field="pausable"]', root).checked,
      burnEnabled: $('[data-field="burnEnabled"]', root).checked,
      burnFee: Math.max(
        0,
        Math.min(5, Number($('[data-field="burnFee"]', root).value || 0))
      ),
      devEnabled: $('[data-field="devEnabled"]', root).checked,
      devFee: Math.max(
        0,
        Math.min(5, Number($('[data-field="devFee"]', root).value || 0))
      ),
    };
  }

  async function connectWallet(btn, statusEl) {
    if (!window.ethereum) {
      setStatus(statusEl, I18N.no_wallet || "MetaMask not detected.", "error");
      return null;
    }
    try {
      await window.ethereum.request({ method: "eth_requestAccounts" });
      const provider = new ethers.BrowserProvider(window.ethereum);
      const signer = await provider.getSigner();
      const addr = await signer.getAddress();
      const net = await provider.getNetwork();
      return { provider, signer, address: addr, chainId: Number(net.chainId) };
    } catch (err) {
      console.warn(err);
      setStatus(
        statusEl,
        I18N.tx_cancelled || "Transaction cancelled.",
        "warn"
      );
      return null;
    }
  }

  function updateButtonForState(btn, connected, supported, chainId) {
    if (btn && btn.classList && btn.classList.contains("is-loading")) return;
    const noneEnabled =
      !Array.isArray(CFG.allowedChainIds) || CFG.allowedChainIds.length === 0;

    if (noneEnabled) {
      btn.textContent = I18N.no_networks || "No networks enabled in settings";
      btn.dataset.action = "";
      btn.disabled = true;
      btn.title = I18N.no_networks || "No networks enabled in settings";
      return;
    }

    if (!connected) {
      btn.textContent = I18N.connect_wallet || "Connect Wallet";
      btn.dataset.action = "connect";
      btn.disabled = false;
      btn.title = "";
      return;
    }

    if (!supported) {
      btn.textContent = I18N.switch_network || "Switch to a supported network";
      btn.dataset.action = "switch";
      btn.disabled = false;
      btn.title = I18N.unsupported || "Unsupported network";
      return;
    }

    const chainName = CHAINS[chainId]?.name || "";
    if (chainName && I18N.create_on_chain) {
      try {
        btn.textContent = I18N.create_on_chain.replace("%s", chainName);
      } catch (_) {
        btn.textContent = `Create a token on ${chainName}`;
      }
    } else {
      btn.textContent = I18N.create_token || "Create Token";
    }
    btn.dataset.action = "create";
    btn.disabled = false;
    btn.title = "";
  }

  // Render supported networks list under the button
  function renderSupported(root) {
    const box = $(".tm-supported", root);
    if (!box) return;
    const allowed = (CFG.allowedChainIds || []).map((id) =>
      Number(toDecString(id))
    );
    if (!allowed.length) {
      box.textContent = I18N.no_networks || "No networks enabled in settings";
      box.className = "tm-supported tm-muted";
      return;
    }
    const names = allowed.map((id) => CHAINS[id]?.name).filter(Boolean);
    const text = `${
      I18N.supported_networks || "Supported networks:"
    } ${names.join(", ")}`;
    box.textContent = text;
    box.className = "tm-supported";
  }

  async function initComponent(root) {
    const statusEl = $(".tm-status", root);
    const btn = $("[data-action]", root);
    const feeEl = $(".tm-fee", root);
    const connEl = $(".tm-connected", root);

    const supplyEl = $('[data-field="supply"]', root);
    if (supplyEl) {
      supplyEl.min = "1";
      supplyEl.step = "1000000";
      const normalize = () => {
        let v = Number(supplyEl.value);
        if (!Number.isFinite(v)) v = 1;
        v = Math.floor(v);
        if (v < 1) v = 1;
        if (v >= 1_000_000) {
          v = Math.round(v / 1_000_000) * 1_000_000;
          if (v < 1_000_000) v = 1_000_000;
        }
        supplyEl.value = String(v);
      };
      supplyEl.addEventListener("blur", normalize);
      supplyEl.addEventListener("input", () => {
        if (supplyEl.value === "" || supplyEl.value === "0")
          supplyEl.value = "1";
      });
    }

    let wallet = null;

    async function refreshUI() {
      let connected = false;
      let supported = false;
      let sym = "ETH";
      let chainId = 56;
      let addr = "";

      try {
        if (window.ethereum) {
          const provider = new ethers.BrowserProvider(window.ethereum);
          const net = await provider.getNetwork();
          chainId = Number(net.chainId);
          const accounts = await provider.listAccounts();
          if (accounts && accounts.length) {
            // ethers v6 returns strings; normalize just in case
            const raw =
              typeof accounts[0] === "string"
                ? accounts[0]
                : accounts[0]?.address;
            addr = raw ? ethers.getAddress(raw) : "";
            connected = !!addr;
          }
          supported = isAllowedChain(chainId);
          sym = CHAINS[chainId]?.sym || sym;
        }
      } catch (_) {}

      // render "Connected: 0x123…abcd" under Supported networks
      if (connEl) {
        if (connected) {
          connEl.className = "tm-connected ok";
          const label = I18N.connected || "Connected";
          connEl.textContent = `${label}: ${shortAddr(addr)}`;
        } else {
          connEl.className = "tm-connected muted";
          connEl.textContent = I18N.not_connected || "Wallet not connected";
        }
      }

      const state = getState(root);
      const { vendorSubtotal, siteSubtotal, total } = calcTotals(
        state,
        chainId
      );
      const nothingEnabled =
        !Array.isArray(CFG.allowedChainIds) || CFG.allowedChainIds.length === 0;

      if (!supported || nothingEnabled || !total || total <= 0) {
        feeEl.textContent = "";
        feeEl.style.display = "none";
      } else {
        feeEl.style.display = "";
        if (CFG.showFeeBreakdown) {
          feeEl.textContent = `≈ ${total} ${sym} (vendor: ${vendorSubtotal}, site: ${siteSubtotal})`;
        } else {
          feeEl.textContent = `≈ ${total} ${sym}`;
        }
      }
      updateButtonForState(btn, connected, supported, chainId);
      renderSupported(root);
    }

    root.addEventListener("input", () => refreshUI());

    if (window.ethereum) {
      window.ethereum.on?.("accountsChanged", () => {
        wallet = null;
        refreshUI();
      });
      window.ethereum.on?.("chainChanged", () => {
        wallet = null;
        refreshUI();
      });
    }

    btn.addEventListener("click", async () => {
      const action = btn.dataset.action;
      if (action === "connect") {
        wallet = await connectWallet(btn, statusEl);
        await refreshUI();
        return;
      }
      if (action === "switch") {
        await switchToSupportedNetwork();
        setTimeout(refreshUI, 800);
        return;
      }
      if (action !== "create") return;

      const state = getState(root);
      if (!state.name || !state.symbol) {
        setStatus(statusEl, I18N.missing_info || "Missing Information", "warn");
        return;
      }
      if (!wallet) {
        wallet = await connectWallet(btn, statusEl);
        if (!wallet) return;
      }

      if (!isAllowedChain(wallet.chainId)) {
        setStatus(statusEl, I18N.wrong_network || "Wrong Network", "error");
        return;
      }

      if (
        (state.burnEnabled ? state.burnFee : 0) +
          (state.devEnabled ? state.devFee : 0) >
        10
      ) {
        setStatus(statusEl, I18N.fee_limit || "Fee Limit Exceeded", "error");
        return;
      }

      const vendorReceiver = (CFG.receiverWallet || "").trim();
      if (!vendorReceiver || !ethers.isAddress(vendorReceiver)) {
        setStatus(
          statusEl,
          I18N.config_error || "Receiver misconfigured.",
          "error"
        );
        return;
      }

      const siteCollector = (CFG.siteCollectorWallet || "").trim();

      btn.disabled = true;
      btn.classList.add("is-loading");
      btn.setAttribute("aria-busy", "true");
      setStatus(statusEl, "");

      const chainInfo = CHAINS[wallet.chainId] || {};
      const chainKey = chainInfo.chainKey || `CHAIN_${wallet.chainId}`;
      const sym = chainInfo.sym || "ETH";

      const { vendorSubtotal, siteSubtotal, total } = calcTotals(
        state,
        wallet.chainId
      );

      // --- Preflight balance check ---
      try {
        const bal = await wallet.provider.getBalance(wallet.address); // BigInt
        const need = addBn(toWeiStr(vendorSubtotal), toWeiStr(siteSubtotal)); // BigInt (value only)
        if (bal < need) {
          setStatus(
            statusEl,
            `Insufficient balance. You need about ${total} ${sym} for fees (plus gas).`,
            "warn"
          );
          btn.classList.remove("is-loading");
          btn.removeAttribute("aria-busy");
          btn.disabled = false;
          await refreshUI();
          return;
        }
      } catch (_) {
        // If we can't read balance, continue; send will still be scrubbed below
      }

      // 1) Pay vendor
      let paymentTxHash = null;
      try {
        if (vendorSubtotal > 0) {
          const tx1 = await wallet.signer.sendTransaction({
            to: vendorReceiver,
            value: toWeiStr(vendorSubtotal),
          });
          await tx1.wait();
          paymentTxHash = tx1.hash;
        }
      } catch (err) {
        console.error(err);
        setStatus(statusEl, I18N.payment_failed || friendlyError(err), "error");
        // If i18n string is too generic, show scrubbed message:
        if (!I18N.payment_failed) {
          setStatus(statusEl, friendlyError(err), "error");
        }
        btn.classList.remove("is-loading");
        btn.removeAttribute("aria-busy");
        btn.disabled = false;
        await refreshUI();
        return;
      }

      // 2) Pay site owner (optional)
      try {
        if (siteSubtotal > 0) {
          if (!siteCollector || !ethers.isAddress(siteCollector)) {
            throw new Error(
              "Site fee configured but Fee Collector wallet is missing/invalid in settings."
            );
          }
          const tx2 = await wallet.signer.sendTransaction({
            to: siteCollector,
            value: toWeiStr(siteSubtotal),
          });
          await tx2.wait();
        }
      } catch (err) {
        console.error(err);
        const msg =
          I18N.payment_failed || "Payment failed. Check balance and try again.";
        setStatus(statusEl, msg, "error");
        // Optional: show a scrubbed hint instead of raw details
        setStatus(statusEl, friendlyError(err), "warn");
        btn.classList.remove("is-loading");
        btn.removeAttribute("aria-busy");
        btn.disabled = false;
        await refreshUI();
        return;
      }

      // 3) Build
      let solidityCode = null;
      try {
        const buildResp = await safeFetch(apiPath("/build"), {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({
            chain: chainKey,
            txHash: paymentTxHash,
            payer: wallet.address,
            mintable: state.mintable,
            burnable: state.burnable,
            pausable: state.pausable,
            burnEnabled: state.burnEnabled,
            devEnabled: state.devEnabled,
          }),
        });
        solidityCode = buildResp.code;
        if (!solidityCode)
          throw new Error("Build did not return Solidity code.");
      } catch (err) {
        console.error(err);
        setStatus(statusEl, `Build failed: ${err.message || err}`, "error");
        btn.classList.remove("is-loading");
        btn.removeAttribute("aria-busy");
        btn.disabled = false;
        await refreshUI();
        return;
      }

      // 4) Compile
      let abi, bytecode;
      try {
        const compData = await safeFetch(apiPath("/compile"), {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ source: solidityCode }),
        });
        if (compData.error) throw new Error(compData.error);
        abi = compData.abi;
        bytecode = compData.bytecode;
        if (!abi || !bytecode)
          throw new Error("Compiler returned no ABI/bytecode.");
      } catch (err) {
        console.error(err);
        setStatus(statusEl, `Compile failed: ${err.message || err}`, "error");
        btn.classList.remove("is-loading");
        btn.removeAttribute("aria-busy");
        btn.disabled = false;
        await refreshUI();
        return;
      }

      // 5) Deploy
      try {
        const factory = new ethers.ContractFactory(
          abi,
          bytecode,
          wallet.signer
        );
        const totalSupply = ethers.parseUnits(
          String(state.supply),
          state.decimals
        );
        const args = [
          state.name,
          state.symbol,
          state.decimals,
          totalSupply,
          wallet.address,
        ];
        const argTypes = ["string", "string", "uint8", "uint256", "address"];
        if (state.burnEnabled) {
          args.push(state.burnFee);
          argTypes.push("uint8");
        }
        if (state.devEnabled) {
          args.push(state.devFee);
          argTypes.push("uint8");
        }

        const contract = await factory.deploy(...args);
        await contract.waitForDeployment();
        const address = await contract.getAddress();

        const coder = new ethers.AbiCoder();
        const encoded = coder.encode(argTypes, args).replace(/^0x/, "");

        // 6a) Save to backend (fee-verified insert)
        try {
          const chainSlug = (
            chainInfo.chainKey || `CHAIN_${wallet.chainId}`
          ).toLowerCase();

          await safeFetch(apiPath("/tokens/insert"), {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
              blockchain: chainSlug, // e.g. "bnb", "ethereum", "polygon", ...

              creator_wallet: wallet.address,
              token_contract: address,
              contract_source: solidityCode,
              compiler_version: "v0.8.21+commit.d9974bed",
              constructor_args: encoded,
              optimizer_enabled: true,
              optimizer_runs: 200,
              abi,
              chain: chainKey, // e.g. "BNB", "ETHEREUM", "POLYGON"
              txHash: paymentTxHash || "", // required only if vendor fee > 0
              payer: wallet.address,
              mintable: !!state.mintable,
              burnable: !!state.burnable,
              pausable: !!state.pausable,
              burnEnabled: !!state.burnEnabled,
              devEnabled: !!state.devEnabled,
            }),
          });
        } catch (saveErr) {
          console.error(saveErr);
          setStatus(
            statusEl,
            (I18N.save_failed || "Saved with warnings") +
              `: ${saveErr.message || ""}`,
            "warn"
          );
        }

        // 6b) Save to WordPress DB via plugin REST (authorized by key)
        try {
          const explorer =
            (CHAINS[wallet.chainId]?.explorer || "") + "/address/" + address;

          if (CFG.ingestUrl && CFG.ingestKey) {
            await safeFetch(CFG.ingestUrl, {
              method: "POST",
              headers: {
                "Content-Type": "application/json",
                "X-TM-Key": CFG.ingestKey,
              },
              body: JSON.stringify({
                chain_id: wallet.chainId,
                chain_key: chainKey,
                chain_name: chainInfo.name || "",
                token_address: address,
                creator_wallet: wallet.address,
                tx_hash: paymentTxHash || "",
                name: state.name,
                symbol: state.symbol,
                decimals: state.decimals,
                supply: String(state.supply),
                burnable: state.burnable ? 1 : 0,
                mintable: state.mintable ? 1 : 0,
                pausable: state.pausable ? 1 : 0,
                burn_enabled: state.burnEnabled ? 1 : 0,
                dev_enabled: state.devEnabled ? 1 : 0,
                burn_fee_pct: state.burnEnabled
                  ? Number(state.burnFee || 0)
                  : 0,
                dev_fee_pct: state.devEnabled ? Number(state.devFee || 0) : 0,
                vendor_fee: Number(calcVendorSubtotal(state, wallet.chainId)),
                site_fee: Number(calcSiteSubtotal(state, wallet.chainId)),
                total_fee: Number(calcTotals(state, wallet.chainId).total),
                explorer_url: explorer,
              }),
            });
          }
        } catch (wpErr) {
          console.warn("WP ingest failed:", wpErr);
          // Do not block the UX if ingest fails
        }

        const explorer =
          (CHAINS[wallet.chainId]?.explorer || "") + "/address/" + address;
        setStatus(
          statusEl,
          `${I18N.deployed || "Token Successfully Deployed"} — ${address}`,
          "ok"
        );

        btn.classList.remove("is-loading");
        btn.removeAttribute("aria-busy");
        btn.disabled = false;
        await refreshUI();

        const a = document.createElement("a");
        a.href = explorer;
        a.target = "_blank";
        a.rel = "noopener";
        a.textContent = explorer;
        const p = document.createElement("p");
        p.appendChild(a);
        statusEl.appendChild(p);

        // Reset UI
        $('[data-field="name"]', root).value = "";
        $('[data-field="symbol"]', root).value = "";
        $('[data-field="supply"]', root).value = "21000000";
        $('[data-field="decimals"]', root).value = "18";
        $('[data-field="burnable"]', root).checked = false;
        $('[data-field="mintable"]', root).checked = false;
        $('[data-field="pausable"]', root).checked = false;
        $('[data-field="burnEnabled"]', root).checked = false;
        $('[data-field="burnFee"]', root).value = "1";
        $('[data-field="devEnabled"]', root).checked = false;
        $('[data-field="devFee"]', root).value = "1";
        await refreshUI();
      } catch (err) {
        console.error(err);
        setStatus(
          statusEl,
          I18N.deploy_failed || "Deployment failed. Please try again.",
          "error"
        );
        // Friendly hint (no raw stack):
        setStatus(statusEl, friendlyError(err), "warn");
        btn.classList.remove("is-loading");
        btn.removeAttribute("aria-busy");
        btn.disabled = false;
        await refreshUI();
      }
    });

    await refreshUI();
  }

  $$(".token-minter").forEach(initComponent);
})();
