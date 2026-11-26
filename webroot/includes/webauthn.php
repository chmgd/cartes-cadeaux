<?php
// WebAuthn minimaliste : empreinte digitale / Face ID (authentificateur du téléphone).
// Gère les clés ES256 (P-256) et RS256. Sans dépendance externe.
// Nécessite HTTPS avec un certificat valide (l'empreinte est refusée en clair ou sur certificat auto-signé).

function wb_b64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function wb_b64url_decode(string $data): string {
    $pad = strlen($data) % 4;
    if ($pad > 0) {
        $data .= str_repeat('=', 4 - $pad);
    }
    $out = base64_decode(strtr($data, '-_', '+/'), true);
    return $out === false ? '' : $out;
}

// Défi aléatoire (32 octets binaires). Stocké en session, renvoyé en base64url au navigateur.
function wb_challenge(): string {
    return random_bytes(32);
}

function wb_sha256(string $s): string {
    return hash('sha256', $s, true);
}

// Origine attendue côté serveur : https://host
function wb_origin(): string {
    return 'https://' . ($_SERVER['HTTP_HOST'] ?? '');
}

// Relying Party ID = nom d'hôte (sans port)
function wb_rp_id(): string {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return preg_replace('/:\d+$/', '', $host);
}

// Décodeur CBOR minimal (entiers, textes, octets, tableaux, maps) : suffisant pour COSE.
function wb_cbor_decode(string $data, int &$offset = 0) {
    if ($offset >= strlen($data)) {
        throw new Exception('CBOR tronqué');
    }
    $ib = ord($data[$offset]);
    $mt = $ib >> 5;
    $ai = $ib & 0x1f;
    $offset++;

    if ($ai < 24) {
        $val = $ai;
    } elseif ($ai === 24) {
        $val = ord($data[$offset]);
        $offset++;
    } elseif ($ai === 25) {
        $val = unpack('n', substr($data, $offset, 2))[1];
        $offset += 2;
    } elseif ($ai === 26) {
        $val = unpack('N', substr($data, $offset, 4))[1];
        $offset += 4;
    } elseif ($ai === 27) {
        $val = unpack('J', substr($data, $offset, 8))[1];
        $offset += 8;
    } else {
        throw new Exception('CBOR longueur indéfinie non supportée');
    }

    if ($mt === 0) {
        return $val;
    }
    if ($mt === 1) {
        return -1 - $val;
    }
    if ($mt === 2 || $mt === 3) {
        $s = substr($data, $offset, $val);
        $offset += $val;
        return $s;
    }
    if ($mt === 4) {
        $a = [];
        for ($i = 0; $i < $val; $i++) {
            $a[] = wb_cbor_decode($data, $offset);
        }
        return $a;
    }
    if ($mt === 5) {
        $m = [];
        for ($i = 0; $i < $val; $i++) {
            $k = wb_cbor_decode($data, $offset);
            $m[$k] = wb_cbor_decode($data, $offset);
        }
        return $m;
    }
    throw new Exception('Type CBOR non supporté');
}

// Encodage DER d'une longueur
function wb_der_len(int $len): string {
    if ($len < 0x80) {
        return chr($len);
    }
    $b = '';
    while ($len > 0) {
        $b = chr($len & 0xff) . $b;
        $len >>= 8;
    }
    return chr(0x80 | strlen($b)) . $b;
}

// Entier DER positif (bit de tête si nécessaire)
function wb_der_integer(string $bytes): string {
    $b = ltrim($bytes, "\x00");
    if ($b === '') {
        $b = "\x00";
    }
    if (ord($b[0]) & 0x80) {
        $b = "\x00" . $b;
    }
    return "\x02" . wb_der_len(strlen($b)) . $b;
}

// Clé publique COSE → PEM (ES256 P-256 ou RS256)
function wb_cose_to_pem(array $cose): string {
    $alg = $cose[3] ?? 0;
    if ($alg === -7) { // ES256
        $x = $cose[-2] ?? '';
        $y = $cose[-3] ?? '';
        if ($x === '' || $y === '') {
            throw new Exception('Clé ES256 incomplète');
        }
        $point = "\x04" . $x . $y;
        $algId = "\x06\x07\x2a\x86\x48\xce\x3d\x02\x01" . "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
        $spkiInner = "\x30" . wb_der_len(strlen($algId)) . $algId;
        $bitString = "\x03" . wb_der_len(strlen($point) + 1) . "\x00" . $point;
        $seq = $spkiInner . $bitString;
        $der = "\x30" . wb_der_len(strlen($seq)) . $seq;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }
    if ($alg === -257) { // RS256
        $n = $cose[-1] ?? '';
        $e = $cose[-2] ?? '';
        if ($n === '' || $e === '') {
            throw new Exception('Clé RS256 incomplète');
        }
        $rsaSeq = wb_der_integer($n) . wb_der_integer($e);
        $rsaSeq = "\x30" . wb_der_len(strlen($rsaSeq)) . $rsaSeq;
        $algId = "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $spkiInner = "\x30" . wb_der_len(strlen($algId)) . $algId;
        $bitString = "\x03" . wb_der_len(strlen($rsaSeq) + 1) . "\x00" . $rsaSeq;
        $seq = $spkiInner . $bitString;
        $der = "\x30" . wb_der_len(strlen($seq)) . $seq;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }
    throw new Exception('Algorithme WebAuthn non supporté');
}

// Parse l'attestationObject de l'enregistrement → [credentialId, cose, signCount, rpIdHash, flags]
function wb_parse_attestation(string $attObj): array {
    $offset = 0;
    $cbor = wb_cbor_decode($attObj, $offset);
    if (!is_array($cbor) || empty($cbor['authData'])) {
        throw new Exception('attestationObject invalide');
    }
    $authData = $cbor['authData'];
    if (strlen($authData) < 37) {
        throw new Exception('authData invalide');
    }
    $rpIdHash = substr($authData, 0, 32);
    $flags = ord($authData[32]);
    $signCount = unpack('N', substr($authData, 33, 4))[1];
    if (!($flags & 0x40)) {
        throw new Exception('Aucune donnée de clé attestée');
    }
    $pos = 37 + 16; // + aaguid
    $credIdLen = unpack('n', substr($authData, $pos, 2))[1];
    $pos += 2;
    $credId = substr($authData, $pos, $credIdLen);
    $pos += $credIdLen;
    $o2 = 0;
    $cose = wb_cbor_decode(substr($authData, $pos), $o2);
    if (!is_array($cose)) {
        throw new Exception('Clé publique invalide');
    }
    return [$credId, $cose, $signCount, $rpIdHash, $flags];
}

// Vérifie la signature d'une assertion
function wb_verify_signature(array $cose, string $clientDataJSON, string $authData, string $signature): bool {
    try {
        $pem = wb_cose_to_pem($cose);
    } catch (Exception $e) {
        return false;
    }
    $key = openssl_pkey_get_public($pem);
    if ($key === false) {
        return false;
    }
    $data = $authData . wb_sha256($clientDataJSON);
    $alg = $cose[3] ?? 0;
    if ($alg === -7) { // ES256
        if (strlen($signature) === 64) {
            $der = wb_der_integer(substr($signature, 0, 32)) . wb_der_integer(substr($signature, 32, 32));
            $derSig = "\x30" . wb_der_len(strlen($der)) . $der;
            if (openssl_verify($data, $derSig, $key, OPENSSL_ALGO_SHA256) === 1) {
                return true;
            }
        }
        // Certains authentificateurs renvoient la signature déjà encodée en DER
        return openssl_verify($data, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }
    if ($alg === -257) { // RS256 : signature DER directe
        return openssl_verify($data, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }
    return false;
}

// Clé COSE → JSON stockable : les champs binaires (x, y, n, e) passent en base64,
// sinon json_encode échoue sur des octets arbitraires et la clé est perdue.
function wb_cose_export(array $cose): string {
    $out = [];
    foreach ($cose as $k => $v) {
        $out[(string)$k] = is_string($v) ? 'b64:' . base64_encode($v) : $v;
    }
    $json = json_encode($out);
    return $json === false ? '' : $json;
}

// JSON stocké → clé COSE
function wb_cose_import(string $json): ?array {
    $raw = json_decode($json, true);
    if (!is_array($raw)) {
        return null;
    }
    $out = [];
    foreach ($raw as $k => $v) {
        if (is_string($v) && strncmp($v, 'b64:', 4) === 0) {
            $bin = base64_decode(substr($v, 4), true);
            if ($bin === false) {
                return null;
            }
            $v = $bin;
        }
        $out[$k] = $v;
    }
    return $out;
}

// Vérification complète d'une assertion webauthn.get (déverrouillage)
function wb_verify_assertion(int $userId, string $credIdB64, string $clientDataJSON, string $authData, string $signature, string $challenge): array {
    $credId = wb_b64url_decode($credIdB64);
    if ($credId === '') {
        return ['ok' => false, 'error' => 'Identifiant invalide.'];
    }

    $st = db()->prepare('SELECT * FROM webauthn_keys WHERE user_id = :u AND credential_id = :c');
    $st->execute([':u' => $userId, ':c' => base64_encode($credId)]);
    $key = $st->fetch();
    if (!$key) {
        return ['ok' => false, 'error' => 'Empreinte inconnue. Enregistrez-la à nouveau.'];
    }

    return wb_check_assertion($key, $clientDataJSON, $authData, $signature, $challenge);
}

// Connexion par empreinte : la clé seule identifie le compte (aucun compte donné a priori)
function wb_login_credential(string $credIdB64, string $clientDataJSON, string $authData, string $signature, string $challenge): array {
    $key = wb_credential_row($credIdB64);
    if (!$key) {
        return ['ok' => false, 'error' => 'Aucune empreinte enregistrée pour ce site. Connectez-vous une fois avec votre mot de passe.'];
    }

    $res = wb_check_assertion($key, $clientDataJSON, $authData, $signature, $challenge);
    if ($res['ok']) {
        $res['user_id'] = (int)$key['user_id'];
    }
    return $res;
}

// Clé enregistrée correspondant à un credential_id, ou null
function wb_credential_row(string $credIdB64): ?array {
    $credId = wb_b64url_decode($credIdB64);
    if ($credId === '') {
        return null;
    }
    $st = db()->prepare('SELECT * FROM webauthn_keys WHERE credential_id = :c');
    $st->execute([':c' => base64_encode($credId)]);
    $key = $st->fetch();
    return $key ?: null;
}

// Contrôle d'une assertion sur une clé déjà identifiée
function wb_check_assertion(array $key, string $clientDataJSON, string $authData, string $signature, string $challenge): array {
    $cd = json_decode($clientDataJSON, true);
    if (!is_array($cd) || ($cd['type'] ?? '') !== 'webauthn.get') {
        return ['ok' => false, 'error' => 'Réponse invalide (type).'];
    }
    if (!hash_equals(wb_b64url_encode($challenge), $cd['challenge'] ?? '')) {
        return ['ok' => false, 'error' => 'Défi invalide.'];
    }
    if (($cd['origin'] ?? '') !== wb_origin()) {
        return ['ok' => false, 'error' => 'Origine invalide.'];
    }
    if (strlen($authData) < 37) {
        return ['ok' => false, 'error' => 'Données d\'authentification invalides.'];
    }
    if (!hash_equals(wb_sha256(wb_rp_id()), substr($authData, 0, 32))) {
        return ['ok' => false, 'error' => 'Site invalide.'];
    }
    $flags = ord($authData[32]);
    if (!($flags & 0x01)) {
        return ['ok' => false, 'error' => 'Présence utilisateur non confirmée.'];
    }
    if (!($flags & 0x04)) {
        return ['ok' => false, 'error' => 'Vérification biométrique non confirmée.'];
    }
    $signCount = unpack('N', substr($authData, 33, 4))[1];
    if ((int)$key['sign_count'] > 0 && $signCount < (int)$key['sign_count']) {
        return ['ok' => false, 'error' => 'Réponse rejouée.'];
    }

    $cose = wb_cose_import((string)$key['public_key']);
    if ($cose === null) {
        return ['ok' => false, 'error' => 'Empreinte illisible. Supprimez-la et enregistrez-la à nouveau.'];
    }
    if (!wb_verify_signature($cose, $clientDataJSON, $authData, $signature)) {
        return ['ok' => false, 'error' => 'Signature invalide (' . strlen($signature) . ' octets).'];
    }

    $up = db()->prepare('UPDATE webauthn_keys SET sign_count = :s, last_used = NOW() WHERE id = :i');
    $up->execute([':s' => $signCount, ':i' => $key['id']]);
    return ['ok' => true, 'error' => ''];
}