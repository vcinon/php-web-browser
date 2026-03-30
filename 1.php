<?php
session_start();
$password = "twin"; // Change this!
if (!isset($_SESSION["authenticated"]) && isset($_GET["auth"])) {
    if ($_GET["auth"] === $password) $_SESSION["authenticated"] = true;
}
if (!isset($_SESSION["authenticated"])) {
    echo "<!DOCTYPE html><html><head><title>Auth Required</title><style>body{font-family:monospace;padding:20px}</style></head><body>";
    echo "<h2>Proxy Browser Authentication</h2><form method=\"GET\"><input type=\"password\" name=\"auth\" placeholder=\"Password\"><button>Login</button></form>";
    echo "</body></html>"; exit;
}
$target = isset($_GET["url"]) ? $_GET["url"] : (isset($_POST["url"]) ? $_POST["url"] : "");
$method = $_SERVER["REQUEST_METHOD"];
$cookieFile = "/tmp/proxy_cookies.txt";
$history = isset($_SESSION["history"]) ? $_SESSION["history"] : [];
if ($target && $method === "GET") {
    array_unshift($history, $target);
    $history = array_slice($history, 0, 20);
    $_SESSION["history"] = $history;
}
if (isset($_GET["clear"])) {
    unset($_SESSION["history"]);
    $history = [];
    echo "<script>alert(\"History cleared\"); window.location.href=\"?\"</script>"; exit;
}
if (isset($_GET["reset"])) {
    if (file_exists($cookieFile)) unlink($cookieFile);
    echo "<script>alert(\"Cookies cleared\"); window.location.href=\"?url=" . urlencode($target) . "\"</script>"; exit;
}
function fetchUrl($url, $postData = null, $cookieFile) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36");
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HEADERFUNCTION, function($curl, $header) use (&$headers) {
        $len = strlen($header);
        $header = explode(":", $header, 2);
        if (count($header) == 2) $headers[strtolower(trim($header[0]))][] = trim($header[1]);
        return $len;
    });
    if ($postData) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    }
    $response = curl_exec($ch);
    $info = curl_getinfo($ch);
    $error = curl_error($ch);
    curl_close($ch);
    return ["response" => $response, "info" => $info, "error" => $error, "headers" => $headers];
}
if ($target) {
    $postData = ($method === "POST") ? $_POST : null;
    $result = fetchUrl($target, $postData, $cookieFile);
    $response = $result["response"];
    $info = $result["info"];
    $error = $result["error"];
    $headers = $result["headers"];
    $contentType = $info["content_type"];
    if ($error) {
        echo "<!DOCTYPE html><html><head><title>Error</title><style>body{font-family:monospace;padding:20px;background:#f0f0f0}</style></head><body>";
        echo "<h2>Error fetching URL</h2><pre>$error</pre>";
        echo "<a href=\"?\">Back</a></body></html>";
        exit;
    }
    if (strpos($contentType, "text/html") !== false) {
        $baseUrl = $target;
        $response = preg_replace_callback("/(<base[^>]+href=[\"'])([^\"']+)([\"'])/i", function($m) use ($baseUrl) {
            $url = $m[2];
            if (!preg_match("/^https?:\/\//i", $url)) $url = rtrim($baseUrl, "/") . "/" . ltrim($url, "/");
            return $m[1] . $url . $m[3];
        }, $response);
        $response = preg_replace_callback("/(href|src|action)=[\"']([^\"']*)[\"']/i", function($m) use ($baseUrl) {
            $attr = $m[1];
            $url = $m[2];
            if (preg_match("/^(javascript:|#|mailto:|tel:)/i", $url)) return $m[0];
            if (preg_match("/^https?:\/\//i", $url)) {
                return "$attr=\"?url=" . urlencode($url) . "\"";
            } elseif (preg_match("/^\//", $url)) {
                $parsed = parse_url($baseUrl);
                $newUrl = $parsed["scheme"] . "://" . $parsed["host"] . $url;
                return "$attr=\"?url=" . urlencode($newUrl) . "\"";
            } else {
                $newUrl = rtrim($baseUrl, "/") . "/" . ltrim($url, "/");
                return "$attr=\"?url=" . urlencode($newUrl) . "\"";
            }
        }, $response);
        $response = preg_replace_callback("/<form([^>]*)action=[\"']([^\"']*)[\"']([^>]*)>/i", function($m) use ($baseUrl) {
            $url = $m[2];
            if (!preg_match("/^https?:\/\//i", $url)) {
                $url = rtrim($baseUrl, "/") . "/" . ltrim($url, "/");
            }
            return "<form{$m[1]}action=\"?url=" . urlencode($url) . "\"{$m[3]}>";
        }, $response);
        $response = str_replace("<head>", "<head><base href=\"?url=" . urlencode($baseUrl) . "\">", $response);
        $debugHtml = "";
        if (isset($_GET["debug"])) {
            $debugHtml = "<div style=\"background:#f0f0f0;border:1px solid #ccc;padding:10px;margin:10px;font-size:12px;font-family:monospace;\">";
            $debugHtml .= "<strong>Debug Info:</strong><br>";
            $debugHtml .= "URL: " . htmlspecialchars($target) . "<br>";
            $debugHtml .= "Status: " . $info["http_code"] . "<br>";
            $debugHtml .= "Content-Type: " . $contentType . "<br>";
            $debugHtml .= "Size: " . strlen($response) . " bytes<br>";
            $debugHtml .= "Time: " . $info["total_time"] . "s<br>";
            $debugHtml .= "</div>";
            $response = str_replace("<body>", "<body>" . $debugHtml, $response);
        }
    } elseif (strpos($contentType, "image/") !== false) {
        header("Content-Type: $contentType");
        echo $response;
        exit;
    }
    header("Content-Type: text/html; charset=utf-8");
    echo $response;
} else {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Local Browser Proxy</title>
        <style>
            * { box-sizing: border-box; }
            body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 20px; background: #f5f5f5; }
            .container { max-width: 1200px; margin: 0 auto; }
            .header { background: #2c3e50; color: white; padding: 15px; border-radius: 5px; margin-bottom: 20px; }
            .nav-bar { background: white; padding: 15px; border-radius: 5px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
            .url-form { display: flex; gap: 10px; margin-bottom: 15px; }
            .url-input { flex: 1; padding: 10px; border: 1px solid #ddd; border-radius: 3px; font-size: 14px; }
            button { padding: 10px 20px; background: #3498db; color: white; border: none; border-radius: 3px; cursor: pointer; }
            button:hover { background: #2980b9; }
            .btn-danger { background: #e74c3c; }
            .btn-danger:hover { background: #c0392b; }
            .btn-secondary { background: #95a5a6; }
            .quick-links { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 15px; }
            .quick-link { background: #ecf0f1; padding: 5px 10px; border-radius: 3px; text-decoration: none; color: #2c3e50; font-size: 12px; }
            .quick-link:hover { background: #bdc3c7; }
            .history { background: white; padding: 15px; border-radius: 5px; margin-bottom: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
            .history h3 { margin: 0 0 10px 0; font-size: 14px; }
            .history-list { display: flex; flex-wrap: wrap; gap: 5px; }
            .history-item { background: #ecf0f1; padding: 3px 8px; border-radius: 3px; font-size: 11px; text-decoration: none; color: #2c3e50; }
            .history-item:hover { background: #bdc3c7; }
            .info { background: #fff3cd; border: 1px solid #ffc107; padding: 10px; border-radius: 3px; margin-bottom: 20px; font-size: 12px; }
            .info a { color: #856404; }
            .frame-container { background: white; border-radius: 5px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
            iframe { width: 100%; height: 800px; border: none; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h2>🌐 Local Network Browser Proxy</h2>
                <p>Browse local network resources (router, localhost, etc.) through this proxy</p>
            </div>
            <div class="nav-bar">
                <form class="url-form" method="GET" action="">
                    <input type="text" name="url" class="url-input" placeholder="Enter URL (e.g., http://193.194.91.129)" value="<?php echo isset($_GET["url"]) ? htmlspecialchars($_GET["url"]) : ""; ?>">
                    <button type="submit">Go</button>
                    <button type="button" class="btn-secondary" onclick="window.location.href='?clear=1'">Clear History</button>
                    <button type="button" class="btn-danger" onclick="if(confirm(\'Clear all cookies? You will need to login again.\')) window.location.href=\'?reset=1\'">Clear Cookies</button>
                </form>
                <div class="quick-links">
                    <a href="?url=http://193.194.91.129" class="quick-link">🔧 Router (193.194.91.129)</a>
                    <a href="?url=http://193.194.91.129:80" class="quick-link">🌐 Router:80</a>
                    <a href="?url=https://193.194.91.129:443" class="quick-link">🔒 Router:443</a>
                    <a href="?url=http://localhost" class="quick-link">💻 Localhost</a>
                    <a href="?url=http://127.0.0.1/server-status" class="quick-link">📊 Apache Status</a>
                    <a href="?url=http://193.194.91.129:80&debug=1" class="quick-link">🐛 Debug Mode</a>
                </div>
                <?php if (!empty($history)): ?>
                <div class="history">
                    <h3>📜 Recent History (last 20)</h3>
                    <div class="history-list">
                        <?php foreach ($history as $h): ?>
                        <a href="?url=<?php echo urlencode($h); ?>" class="history-item"><?php echo htmlspecialchars(parse_url($h, PHP_URL_HOST) ?: substr($h, 0, 30)); ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                <div class="info">
                    💡 <strong>Tips:</strong> 
                    - Use this to access router admin panel at <?php echo htmlspecialchars($gateway ?? "193.194.91.129"); ?>
                    - Login sessions are preserved via cookies
                    - Add <code>&debug=1</code> to URL to see debug info
                    - For login forms, fill and submit normally
                </div>
            </div>
            <div class="frame-container">
                <iframe src="about:blank" name="browser-frame" id="browser-frame"></iframe>
            </div>
        </div>
        <script>
            const urlParam = new URLSearchParams(window.location.search).get("url");
            if (urlParam) {
                document.getElementById("browser-frame").src = "?url=" + encodeURIComponent(urlParam);
            }
        </script>
    </body>
    </html>
    <?php
}
?>
