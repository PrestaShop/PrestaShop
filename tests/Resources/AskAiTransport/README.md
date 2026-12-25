# Ask AI HTTPS transport: draft maintainer handoff

This is a review-only reproduction bundle for the ps_ask_ai 2.0.0 module.
It is not a fix to PrestaShop core and must not be merged as a substitute for
releasing a corrected module. Please advise the correct Ask AI repository/channel
and whether these resources should be moved there. The companion issue and draft
PR descriptions contain the functional report and related issue research.

## Files

- ask-ai-native-https.patch: one-file module patch, relative to the module root.
- regression.php: isolated offline test harness, not an auto-discovered core test.
- reference.json: official archive/file identities and patch verification.
- test-results.json: local results for the exact submitted harness.

No full module, vendor bundle, shop configuration, account identifier, domain,
customer data, logs, real token or credentials are included. All network replies
in the harness are synthetic. This folder is not an installable test module.

## Reproduction

Obtain the official Classic 9.2.1-6.1 archive from the URL in reference.json.
The module is inside its nested prestashop.zip at modules/ps_ask_ai.
Work only with isolated local copies, not an installed live shop. Keep a pristine
copy and apply the patch to a second copy from that module's root:

```sh
git apply --unidiff-zero --check /path/to/ask-ai-native-https.patch
git apply --unidiff-zero /path/to/ask-ai-native-https.patch
php -n /path/to/regression.php /path/to/pristine/ps_ask_ai /path/to/patched/ps_ask_ai/src/Service/NeuronAiService.php
git apply --unidiff-zero --reverse --check /path/to/ask-ai-native-https.patch
```

The harness pins the reviewed source hashes. It extracts the real private
attachMcpTools method into a dependency harness and uses the actual bundled
transport and MCP client with namespaced curl spies. It does not instantiate the
whole service, bootstrap a shop, rotate tokens, query a database, execute business
tools, contact a provider or make real network calls. The cURL extension is not
required. JSON/SSE, notifications, sessions, native URL preservation, auth failures
and unchanged TLS/redirect options are covered; actual TLS/DNS is not simulated
as a successful live certificate check.

The minimal patch retains the native endpoint, token, timeout and existing parser.
An installation genuinely requiring a container-only internal route must be
qualified separately; an explicit deployment option is outside this small patch.
No upstream module test configuration is present in the distributed archive, so
maintainers may port the harness into their internal suite. No core CI integration
or live reverse-proxy/container/multistore qualification is claimed.

The stored patch uses zero context to avoid whitespace-only context lines inside
a patch tracked as a test resource. Use --unidiff-zero as shown above; application
and reverse application were both verified against the exact official source.
