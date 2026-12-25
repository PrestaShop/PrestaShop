<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace AskAiTransportRegression {
    final class CurlSpy
    {
        public static array $options = [];
        public static array $requests = [];
        public static array $queue = [];
        public static array $response = [];
    }
}

namespace PrestaShop\Module\PsAskAi\Service\Mcp {
    function curl_init()
    {
        return new \stdClass();
    }
    function curl_setopt_array($handle, array $options): bool
    {
        \AskAiTransportRegression\CurlSpy::$options = $options;

        return true;
    }
    function curl_setopt($handle, int $key, $value): bool
    {
        \AskAiTransportRegression\CurlSpy::$options[$key] = $value;

        return true;
    }
    function curl_exec($handle): string|false
    {
        $spy = \AskAiTransportRegression\CurlSpy::class;
        if ($spy::$queue === []) {
            throw new \RuntimeException('Unexpected request; real network is never used');
        }
        $spy::$response = array_shift($spy::$queue);
        $spy::$requests[] = $spy::$options;
        if ($spy::$response['fail'] ?? false) {
            return false;
        }

        return $spy::$response['headers'] . $spy::$response['body'];
    }
    function curl_getinfo($handle, int $key): int
    {
        $r = \AskAiTransportRegression\CurlSpy::$response;

        return $key === \CURLINFO_RESPONSE_CODE ? $r['status'] : strlen($r['headers']);
    }
    function curl_close($handle): void
    {
    }
    function curl_error($handle): string
    {
        return 'Synthetic certificate verification failure';
    }
}

namespace {
    use AskAiTransportRegression\CurlSpy;
    use NeuronAI\MCP\McpException;
    use PrestaShop\Module\PsAskAi\Service\Mcp\LoopbackHttpTransport;

    $assertions = 0;
    function verify(bool $condition, string $message): void
    {
        global $assertions;
        ++$assertions;
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }
    function rejects(callable $callback, string $message): void
    {
        $caught = false;
        try {
            $callback();
        } catch (McpException) {
            $caught = true;
        }
        verify($caught, $message);
    }
    function methodSource(string $source): string
    {
        $start = strpos($source, '    private function attachMcpTools(Agent $agent): void');
        verify($start !== false, 'attachMcpTools must exist');
        $end = strpos($source, "\n    /**", $start);
        verify($end !== false, 'attachMcpTools boundary');

        return substr($source, $start, $end - $start);
    }
    function configOf(object $transport): array
    {
        return (new ReflectionProperty($transport, 'config'))->getValue($transport);
    }
    function response(string $body, int $status = 200, string $extra = ''): array
    {
        return ['status' => $status, 'headers' => "HTTP/1.1 $status Test\r\nContent-Type: application/json\r\n" . $extra . "\r\n", 'body' => $body];
    }
    function jsonResponse(int $id, array $result): string
    {
        return json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_THROW_ON_ERROR);
    }

    if ($argc !== 3) {
        throw new InvalidArgumentException('Usage: php -n regression.php OFFICIAL_MODULE_ROOT PATCHED_NEURON_AI_SERVICE');
    }
    $module = realpath($argv[1]);
    $fixedFile = realpath($argv[2]);
    verify($module !== false && $fixedFile !== false, 'Local source paths');
    $original = file_get_contents($module . '/src/Service/NeuronAiService.php');
    $fixed = file_get_contents($fixedFile);
    verify(hash('sha256', $original) === '73c4963f27e6aa74db80d99f8c21b41a8c286dda3408deea5d28857923ca2f17', 'Official 2.0.0 source identity');
    verify(hash('sha256', $fixed) === '9c3ec2f5a9e0d49cc4e5a3f259270e03f51a627da1301d7e522f935273a20f9d', 'Reviewed patch identity');
    $parserFile = $module . '/src/Service/Mcp/LoopbackHttpTransport.php';
    verify(hash_file('sha256', $parserFile) === 'a45e42c731926f8e1f44c8bab8916a93173ecb3c73c0cf71cf0879dcd9ca9f57', 'Unchanged official transport identity');
    token_get_all($original, TOKEN_PARSE);
    token_get_all($fixed, TOKEN_PARSE);
    $beforeMethod = methodSource($original);
    $afterMethod = methodSource($fixed);
    verify(str_replace($beforeMethod, 'METHOD', $original) === str_replace($afterMethod, 'METHOD', $fixed), 'All other methods are byte-for-byte unchanged');

    $constants = ['CURLOPT_URL', 'CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_HTTPHEADER', 'CURLOPT_RETURNTRANSFER', 'CURLOPT_HEADER', 'CURLOPT_FOLLOWLOCATION', 'CURLOPT_TIMEOUT', 'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_RESOLVE', 'CURLOPT_SSL_VERIFYPEER', 'CURLOPT_SSL_VERIFYHOST', 'CURLINFO_RESPONSE_CODE', 'CURLINFO_HEADER_SIZE'];
    foreach ($constants as $i => $name) {
        if (!defined($name)) {
            define($name, 10000 + $i);
        }
    }
    $vendor = $module . '/vendor/neuron-core/neuron-ai/src';
    require $vendor . '/Exceptions/NeuronException.php';
    require $vendor . '/MCP/McpException.php';
    require $vendor . '/MCP/McpTransportInterface.php';
    require $parserFile;
    require $vendor . '/MCP/McpClient.php';

    // Evaluate the real private method in an isolated dependency harness, not a shop bootstrap.
    class Agent
    {
        public array $tools = [];

        public function addTool(array $tools): void
        {
            $this->tools = $tools;
        }
    }
    class FixtureLogger
    {
        public array $warnings = [];
        public array $infos = [];

        public function warning(string $message, array $context = []): void
        {
            $this->warnings[] = $message;
        }

        public function info(string $message, array $context = []): void
        {
            $this->infos[] = $message;
        }
    }
    class FixtureReporter
    {
        public int $warnings = 0;

        public function captureWarning(string $message, string $code): void
        {
            ++$this->warnings;
        }
    }
    foreach (['Original' => $beforeMethod, 'Fixed' => $afterMethod] as $name => $method) {
        eval('use PrestaShop\\Module\\PsAskAi\\Service\\Mcp\\LoopbackHttpTransport; class ' . $name . 'Attachment {public $mcpServerService;public $logger;public $sentryReporter;public array $captured=[];public array $tools=[];public bool $fail=false;public function __construct($service){$this->mcpServerService=$service;$this->logger=new FixtureLogger();$this->sentryReporter=new FixtureReporter();$this->tools=[new class {public function getName(){return "synthetic_catalog_tool";}}];}public function run(Agent $agent):void{$this->attachMcpTools($agent);}protected function fetchMcpTools(array $config):array{$this->captured=$config;if($this->fail)throw new RuntimeException("Synthetic failure");return $this->tools;}' . $method . '}');
    }
    function fixture(string $class, ?string $url, ?string $token = 'fixture-token-not-secret'): object
    {
        $service = new class($url, $token) {
            public int $tokenReads = 0;

            public function __construct(public ?string $url, public ?string $token)
            {
            }

            public function getMcpServerUrl(): ?string
            {
                return $this->url;
            }

            public function getMcpToken(): ?string
            {
                ++$this->tokenReads;

                return $this->token;
            }
        };

        return new $class($service);
    }
    $url = 'https://shop.example.invalid/mcp/';
    $old = fixture('OriginalAttachment', $url);
    $old->run(new Agent());
    $c = configOf($old->captured['transport']);
    verify($c['url'] === 'http://shop.example.invalid/mcp/', 'Official defect: HTTPS is downgraded');
    verify($c['resolve'] === ['shop.example.invalid:80:127.0.0.1'], 'Official defect: forced IPv4 loopback port 80');
    foreach ([$url, 'https://shop.example.invalid/subdir/mcp/', 'https://shop.example.invalid:8443/mcp/', 'http://localhost:8080/mcp/'] as $endpoint) {
        $f = fixture('FixedAttachment', $endpoint);
        $agent = new Agent();
        $f->run($agent);
        $c = configOf($f->captured['transport']);
        verify($c['url'] === $endpoint && $f->captured['url'] === $endpoint, 'Exact native URL including scheme, port and base path');
        verify(!isset($c['resolve']), 'No forced DNS resolution');
        verify($c['token'] === 'fixture-token-not-secret' && $f->captured['token'] === $c['token'], 'Token forwarded unchanged');
        verify($c['timeout'] === 90, 'Existing timeout retained');
        verify(count($agent->tools) === 1 && count($f->logger->infos) === 1, 'Successful attachment unchanged');
    }
    foreach ([[null, 'fixture-token-not-secret'], [$url, null]] as [$endpoint,$token]) {
        $f = fixture('FixedAttachment', $endpoint, $token);
        $agent = new Agent();
        $f->run($agent);
        verify($agent->tools === [] && $f->captured === [], 'Missing endpoint/token does not attach tools');
        verify(count($f->logger->warnings) === 1, 'Missing endpoint/token warning retained');
        verify($f->mcpServerService->tokenReads === ($endpoint === null ? 0 : 1), 'No token access without endpoint');
    }
    $f = fixture('FixedAttachment', $url);
    $f->tools = [];
    $a = new Agent();
    $f->run($a);
    verify($a->tools === [] && count($f->logger->warnings) === 1, 'Empty catalog warning retained');
    $f = fixture('FixedAttachment', $url);
    $f->fail = true;
    $a = new Agent();
    $f->run($a);
    verify($a->tools === [] && count($f->logger->warnings) === 1 && $f->sentryReporter->warnings === 1, 'Existing failure reporting retained');

    $request = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize'];
    $body = jsonResponse(1, ['tools' => []]);
    $transport = new LoopbackHttpTransport(['url' => $url, 'token' => 'fixture-token-not-secret', 'timeout' => 90]);
    $transport->connect();
    foreach ([$body, "data: $body\n\n", ": ping\r\ndata: {\"jsonrpc\":\"2.0\",\"method\":\"notifications/tools/list_changed\"}\r\n\r\ndata: $body\r\n\r\n"] as $wire) {
        CurlSpy::$queue = [response($wire)];
        $transport->send($request);
        verify($transport->receive() === json_decode($body, true), 'Real transport parses JSON/SSE and preceding notification');
        $options = CurlSpy::$options;
        verify($options[CURLOPT_URL] === $url && !isset($options[CURLOPT_RESOLVE]), 'Real transport retains HTTPS without DNS pinning');
        verify($options[CURLOPT_FOLLOWLOCATION] === false, 'Redirect following remains disabled');
        verify(!isset($options[CURLOPT_SSL_VERIFYPEER]) && !isset($options[CURLOPT_SSL_VERIFYHOST]), 'No TLS verification bypass');
        verify($options[CURLOPT_TIMEOUT] === 90 && $options[CURLOPT_CONNECTTIMEOUT] === 90, 'Existing timeouts retained');
        verify(in_array('Accept: application/json, text/event-stream', $options[CURLOPT_HTTPHEADER], true), 'Both content types requested');
        verify(in_array('Authorization: Bearer fixture-token-not-secret', $options[CURLOPT_HTTPHEADER], true), 'Authentication header retained');
        rejects(fn () => $transport->receive(), 'Consumed response cannot be reused');
    }
    foreach (['', '<html>Wrong virtual host</html>', 'data: invalid'] as $wire) {
        CurlSpy::$queue = [response($wire)];
        $transport->send($request);
        rejects(fn () => $transport->receive(), 'Invalid response rejected');
    }
    foreach ([401, 403] as $status) {
        CurlSpy::$queue = [response('{}', $status)];
        rejects(fn () => $transport->send($request), 'Authentication/authorization errors retained');
    }
    CurlSpy::$queue = [['fail' => true]];
    rejects(fn () => $transport->send($request), 'Certificate/connect failure rejected');
    CurlSpy::$queue = [response($body, 200, "Mcp-Session-Id: fixture-session\r\n")];
    $transport->send($request);
    $transport->receive();
    CurlSpy::$queue = [response($body)];
    $transport->send($request);
    $transport->receive();
    verify(in_array('Mcp-Session-Id: fixture-session', CurlSpy::$options[CURLOPT_HTTPHEADER], true), 'Session forwarded after response');
    $transport->connect();
    CurlSpy::$queue = [response($body)];
    $transport->send($request);
    $transport->receive();
    verify(!in_array('Mcp-Session-Id: fixture-session', CurlSpy::$options[CURLOPT_HTTPHEADER], true), 'New connect discards stale session');

    foreach (['json', 'sse'] as $format) {
        CurlSpy::$requests = [];
        $init = jsonResponse(1, ['protocolVersion' => '2024-11-05', 'capabilities' => ['tools' => new stdClass()], 'serverInfo' => ['name' => 'fixture', 'version' => '1']]);
        $list = jsonResponse(2, ['tools' => [['name' => 'synthetic_catalog_tool', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]]]]);
        if ($format === 'sse') {
            $init = "data: $init\n\n";
            $list = "data: {\"jsonrpc\":\"2.0\",\"method\":\"notifications/tools/list_changed\"}\n\ndata: $list\n\n";
        }
        CurlSpy::$queue = [response($init), response(''), response($list)];
        $t = new LoopbackHttpTransport(['url' => $url, 'token' => 'fixture-token-not-secret']);
        $client = new NeuronAI\MCP\McpClient(['transport' => $t]);
        $tools = $client->listTools();
        verify(count($tools) === 1 && $tools[0]['name'] === 'synthetic_catalog_tool', 'Bundled real client completes initialize/list over ' . $format);
        $methods = array_map(static fn ($options) => json_decode($options[CURLOPT_POSTFIELDS], true)['method'], CurlSpy::$requests);
        verify($methods === ['initialize', 'notifications/initialized', 'tools/list'], 'Catalog protocol only; no tools/call');
        verify(CurlSpy::$queue === [], 'Exactly the three expected synthetic requests');
        unset($client);
    }
    echo json_encode(['success' => true, 'php' => PHP_VERSION, 'assertions' => $assertions, 'live_network_requests' => 0, 'shop_bootstrap' => false, 'business_tool_calls' => 0, 'official_source_verified' => true, 'all_other_methods_unchanged' => true, 'real_bundled_transport_and_mcp_client' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
}
