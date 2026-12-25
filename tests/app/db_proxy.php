<?php
// 시험용 DB 중계기. 아래 표에 쓴 연결이 COMMIT 을 보내면 전하지 않고 끊는다 — 커밋만 실패하는 요청을 만든다.
// 사용: php db_proxy.php 포트 DB호스트 DB포트
[, $port, $dbHost, $dbPort] = $argv;
const WRITES = '/^(INSERT INTO|UPDATE|DELETE FROM) `?tbl_(article|article_attachment|board|file|menu|password_reset|user)`?\s/i';
$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $error) ?: exit(1);
$sockets = [$server]; $peers = []; $fromClient = []; $isWritten = [];
while (true) {
    $ready = $sockets; $write = $except = null;
    stream_select($ready, $write, $except, null);
    foreach ($ready as $socket) {
        if ($socket === $server) {
            $client = stream_socket_accept($server);
            $db = stream_socket_client("tcp://$dbHost:$dbPort");
            $sockets[(int)$client] = $client; $sockets[(int)$db] = $db;
            $peers[(int)$client] = $db; $peers[(int)$db] = $client;
            $fromClient[(int)$client] = true;
            continue;
        }
        $id = (int)$socket;
        if (!isset($peers[$id])) continue;
        $peer = $peers[$id];
        $data = (string)fread($socket, 65536);
        $query = isset($fromClient[$id]) && substr($data, 4, 1) === "\x03" ? ltrim(substr($data, 5)) : '';
        if (preg_match(WRITES, $query)) $isWritten[$id] = true;
        if ($data === '' || (isset($isWritten[$id]) && stripos($query, 'COMMIT') === 0)) {
            foreach ([$id, (int)$peer] as $closed) unset($sockets[$closed], $peers[$closed], $fromClient[$closed], $isWritten[$closed]);
            fclose($socket); fclose($peer);
            continue;
        }
        fwrite($peer, $data);
    }
}
