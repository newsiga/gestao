<?php
/**
 * Migração dos chamados abertos do Movidesk para o helpdesk (HD-03).
 * Plano e decisões: docs/ecossistema/migracao-movidesk.md.
 *
 * Só pela linha de comando, no servidor:
 *   php helpdesk/migrar-movidesk.php                  simulação (padrão): lê tudo, não grava nada
 *   php helpdesk/migrar-movidesk.php --gravar         grava pessoas e chamados
 *   php helpdesk/migrar-movidesk.php --gravar --chamado=9893   só esse chamado (ensaio); aceita lista: --chamado=9893,9457
 *   php helpdesk/migrar-movidesk.php --apagar-migrados          apaga os chamados migrados (antes da definitiva)
 *   php helpdesk/migrar-movidesk.php --apagar-migrados --com-testes   também apaga os chamados de teste do piloto
 *        (abertos no helpdesk antes de 01/01/2027; a numeração deles colidiria com a do Movidesk)
 *   php helpdesk/migrar-movidesk.php --ultimos-chamados         grava em usuarios.ultimo_chamado_em a data do último
 *        chamado de cada cliente no Movidesk (últimos 6 meses), para escolher a quem mandar o acesso (HD-06)
 *
 * O que faz:
 *  1. Pessoas: liga organizações e departamentos do Movidesk às empresas e departamentos
 *     cadastrados (pelo nome; nunca cria cadastro) e cria os usuários ativos dos clientes,
 *     sem senha e sem e-mail. Usuário que já existe (mesmo e-mail) só é ligado.
 *  2. Chamados abertos (Novo, Em atendimento, Parado), menos os criados há mais de um ano:
 *     chamado com o número do Movidesk, cópias, ações (texto, imagens coladas e anexos),
 *     apontamentos e histórico de status.
 * Não envia e-mail. Rodar de novo não duplica: chamado já migrado é pulado.
 * A API do Movidesk aceita poucas chamadas por minuto: o script espera entre elas.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/anexos.php';

$opcoes = getopt('', ['gravar', 'chamado:', 'apagar-migrados', 'com-testes', 'ultimos-chamados']);
$GRAVAR = isset($opcoes['gravar']);
$SO_CHAMADOS = isset($opcoes['chamado']) ? array_values(array_filter(array_map('intval', explode(',', (string) $opcoes['chamado'])))) : [];

const MVD_API = 'https://api.movidesk.com/public/v1';
const MVD_INTERVALO = 6.5;            // segundos entre chamadas à API
const MVD_IDADE_MAX_DIAS = 365;       // abertos criados antes disso não são migrados
const MVD_ANEXO_MAX_MB = 100;         // anexos maiores ficam de fora (com aviso)
// Logotipo de assinatura = imagem exibida (width/height ou style) ou de tamanho real com até MVD_IMAGEM_MAX_PX
// nos dois lados. Antes era por bytes (< 15 KB), o que descartava prints pequenos de planilha (#9801, 16/12/2026).
const MVD_IMAGEM_MAX_PX = 200;        // imagem exibida com até 200 px de largura e altura também (logotipo da Newsiga: 96 x 107)
// Imagens coladas: o link do S3 guardado no texto expira; o arquivo continua no download do Movidesk
const MVD_STORAGE = 'https://newsiga.movidesk.com/Storage/Download?id=';
// Organização do Movidesk com nome diferente da empresa no helpdesk (nomes normalizados)
const MVD_EMPRESA_APELIDOS = ['becker' => 'industrias becker'];
// Cliente ativo sem organização no Movidesk: empresa pelo domínio do e-mail (nome normalizado da empresa no helpdesk).
// Os demais domínios (bv.com.br, cplug, fdsolucoes, severifreitas, gmail, sem e-mail) ficam de fora: decisão do Felipe, 16/12/2026.
const MVD_DOMINIO_EMPRESA = [
    'industriasbecker.com.br'     => 'industrias becker',
    'noronhapescados.com.br'      => 'noronha pescados',
    'tron-ce.com.br'              => 'tron solucoes',
    'tronst.com.br'               => 'tron solucoes',
    'fiabesa.com.br'              => 'fiabesa',
    'grupopq.com'                 => 'pernambuco quimica',
    'mariloucassanitarias.com.br' => 'mari loucas',
];
// Tipo de hora do Movidesk que não existe no helpdesk => tipo usado (nomes normalizados).
// Hora Extra: um apontamento de 1 minuto no #8589 (Becker, 14/04/2026); decisão do Felipe de 15/12/2026.
const MVD_TIPO_HORA_APELIDOS = ['hora extra' => 'horario comercial'];
// Perfis de acesso do Movidesk que veem os chamados da empresa toda
const MVD_PERFIS_GESTAO = ['Clientes - Gestores', 'Clientes - Administradores', 'Gestores Fiabesa'];
// Imagem colada que entra no texto (mesmos tipos de EXT_IMAGEM_EM_LINHA, em email-entrada.php)
const MVD_EXT_IMAGEM = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

$avisos = [];
function msg(string $t): void { echo '[' . date('H:i:s') . '] ' . $t . PHP_EOL; }
function aviso(string $t): void { global $avisos; $avisos[] = $t; msg('AVISO: ' . $t); }

/** Minúsculas, sem acento e sem espaços repetidos: compara nomes de cadastro. */
function normalizar(?string $s): string
{
    $s = mb_strtolower(trim((string) $s));
    $s = strtr($s, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','è'=>'e','í'=>'i','ì'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ò'=>'o','ú'=>'u','ù'=>'u','ü'=>'u','ç'=>'c']);
    return preg_replace('/\s+/', ' ', $s);
}

function mvd_token(): string
{
    $t = getenv('MOVIDESK_TOKEN');
    if ($t) return $t;
    $arq = dirname(__DIR__) . '/private/newsiga-movidesk.php';
    if (is_file($arq)) {
        $c = require $arq;
        if (!empty($c['token'])) return (string) $c['token'];
    }
    throw new RuntimeException('Token do Movidesk não encontrado (MOVIDESK_TOKEN ou private/newsiga-movidesk.php).');
}

/** GET na API, respeitando o intervalo e tentando de novo se a API pedir calma. */
function mvd_get(string $recurso, array $params, bool $json = true)
{
    static $ultima = 0.0;
    $url = MVD_API . '/' . $recurso . '?' . http_build_query(['token' => mvd_token()] + $params, '', '&', PHP_QUERY_RFC3986);
    for ($tentativa = 1; $tentativa <= 5; $tentativa++) {
        $espera = $ultima + MVD_INTERVALO - microtime(true);
        if ($espera > 0) usleep((int) ($espera * 1e6));
        $ultima = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $corpo = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        curl_close($ch);
        if ($codigo === 200 && $corpo !== false) {
            if (!$json) return $corpo;
            $dados = json_decode($corpo, true);
            if (is_array($dados)) return $dados;
            throw new RuntimeException("Resposta inesperada de $recurso: " . mb_substr((string) $corpo, 0, 200));
        }
        if ($codigo === 429 || $codigo >= 500 || $codigo === 0) {
            msg("API $recurso respondeu $codigo $erro; nova tentativa em " . (30 * $tentativa) . ' s');
            sleep(30 * $tentativa);
            continue;
        }
        throw new RuntimeException("API $recurso respondeu HTTP $codigo: " . mb_substr((string) $corpo, 0, 200));
    }
    throw new RuntimeException("API $recurso não respondeu depois de 5 tentativas.");
}

/** Baixa um arquivo (anexo ou imagem colada). Só segue para endereços do Movidesk e do S3 dele. */
function baixar_url(string $url): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 300,
        CURLOPT_MAXFILESIZE => MVD_ANEXO_MAX_MB * 1048576]);
    $corpo = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    if ($codigo !== 200 || $corpo === false || $corpo === '' || !url_do_movidesk($final)) return null;
    return $corpo;
}

function url_do_movidesk(string $url): bool
{
    $p = parse_url($url);
    if (($p['scheme'] ?? '') !== 'https') return false;
    $host = strtolower($p['host'] ?? '');
    return $host === 'api.movidesk.com' || str_ends_with($host, '.movidesk.com')
        || ($host === 's3.amazonaws.com' && str_starts_with($p['path'] ?? '', '/movidesk-files/'));
}

/** Data da API (UTC) no horário de Recife. */
function data_local(?string $utc): ?string
{
    if (!$utc) return null;
    $d = new DateTime(substr($utc, 0, 19), new DateTimeZone('UTC'));
    return $d->setTimezone(new DateTimeZone('America/Recife'))->format('Y-m-d H:i:s');
}

/** Grava um arquivo migrado na pasta de anexos (aceita tipos fora da lista do upload, que só baixam). */
function gravar_arquivo_migrado(PDO $db, int $acaoId, string $nome, string $conteudo, int $inline, string $mes, array &$gravados): void
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($conteudo) ?: 'application/octet-stream';
    if (isset(ANEXO_TIPOS[$mime])) {
        $ext = ANEXO_TIPOS[$mime];
    } else {
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        if (!preg_match('/^[a-z0-9]{1,5}$/', $ext)) $ext = 'bin';
        if (!preg_match('#^(video|audio)/[\w.+-]+$#', $mime)) $mime = 'application/octet-stream';
    }
    $dir = pasta_anexos() . '/' . $mes;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) throw new RuntimeException("Não foi possível criar $dir.");
    $arquivo = $mes . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    if (file_put_contents(pasta_anexos() . '/' . $arquivo, $conteudo) === false) throw new RuntimeException("Não foi possível gravar \"$nome\".");
    $gravados[] = pasta_anexos() . '/' . $arquivo;
    $db->prepare('INSERT INTO anexos (acao_id, nome_original, arquivo, mime, tamanho, inline, criado_em) VALUES (?,?,?,?,?,?,NOW())')
       ->execute([$acaoId, mb_substr(basename($nome), 0, 200) ?: 'arquivo', $arquivo, $mime, strlen($conteudo), $inline]);
}

/**
 * HTML da ação do Movidesk limpo para gravar: mantém parágrafos, quebras, negrito, itálico,
 * listas, tabelas e links; tira estilos, classes, scripts e qualquer outro atributo.
 * As imagens coladas viram marcas @@IMGn@@; devolve [html, lista de [src, pequena, largura exibida]].
 * pequena = exibida com até MVD_IMAGEM_MAX_PX de largura e altura (logotipo de assinatura).
 * largura = a do Movidesk (atributo width ou style width), para a imagem não aparecer maior que lá (#9522).
 */
function html_seguro(string $html): array
{
    $imagens = [];
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="mvd">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $raiz = $doc->getElementById('mvd');
    if (!$raiz) return ['', []];
    $permitidas = ['p','br','b','strong','i','em','u','s','ul','ol','li','table','thead','tbody','tfoot','tr','td','th','a','blockquote','pre','code','h1','h2','h3','h4','h5','h6','hr','sub','sup'];
    $descartar = ['script','style','head','title','meta','link','iframe','object','embed','form','input','button','select','textarea','svg','noscript','video','audio'];
    $limpar = function (DOMNode $no) use (&$limpar, &$imagens, $doc, $permitidas, $descartar) {
        foreach (iterator_to_array($no->childNodes) as $filho) {
            if ($filho instanceof DOMComment) { $no->removeChild($filho); continue; }
            if (!($filho instanceof DOMElement)) continue;
            $tag = strtolower($filho->nodeName);
            if (in_array($tag, $descartar, true)) { $no->removeChild($filho); continue; }
            if ($tag === 'img') {
                $estilo = $filho->getAttribute('style');
                $w = (int) $filho->getAttribute('width') ?: (preg_match('/(?:^|;)\s*width\s*:\s*(\d+)px/i', $estilo, $mw) ? (int) $mw[1] : 0);
                $h = (int) $filho->getAttribute('height') ?: (preg_match('/(?:^|;)\s*height\s*:\s*(\d+)px/i', $estilo, $mh) ? (int) $mh[1] : 0);
                $pequena = $w && $w <= MVD_IMAGEM_MAX_PX && (!$h || $h <= MVD_IMAGEM_MAX_PX);
                $imagens[] = [$filho->getAttribute('src'), $pequena, $w];
                $no->replaceChild($doc->createTextNode('@@IMG' . (count($imagens) - 1) . '@@'), $filho);
                continue;
            }
            $limpar($filho);
            if (!in_array($tag, $permitidas, true)) {
                // div, span, font...: fica o conteúdo; div vira parágrafo para não colar as linhas
                $troca = $tag === 'div' ? $doc->createElement('p') : $doc->createDocumentFragment();
                while ($filho->firstChild) $troca->appendChild($filho->firstChild);
                $no->replaceChild($troca, $filho);
                continue;
            }
            $href = $tag === 'a' ? trim($filho->getAttribute('href')) : '';
            $span = in_array($tag, ['td', 'th'], true) ? [(int) $filho->getAttribute('colspan'), (int) $filho->getAttribute('rowspan')] : [0, 0];
            foreach (iterator_to_array($filho->attributes) as $at) $filho->removeAttribute($at->nodeName);
            if ($tag === 'a' && preg_match('#^(https?://|mailto:)#i', $href)) {
                $filho->setAttribute('href', $href);
                $filho->setAttribute('target', '_blank');
                $filho->setAttribute('rel', 'noopener noreferrer');
            }
            if ($span[0] > 1) $filho->setAttribute('colspan', (string) min($span[0], 50));
            if ($span[1] > 1) $filho->setAttribute('rowspan', (string) min($span[1], 50));
        }
    };
    $limpar($raiz);
    $out = '';
    foreach ($raiz->childNodes as $filho) $out .= $doc->saveHTML($filho);
    // Parágrafos vazios em sequência (comuns no editor do Movidesk) viram um só
    $out = preg_replace('#(<p>(\s|&nbsp;|\x{00A0}|<br>)*</p>\s*){2,}#u', '<p><br></p>', $out);
    return [trim($out), $imagens];
}

/** Conexão nova com o banco do helpdesk (mesmas opções de getDb() em db.php). */
function conectar(): PDO
{
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $pdo->exec("SET time_zone = '-03:00'");
    return $pdo;
}

$db = conectar();

// ---------------------------------------------------------------- apagar migrados
if (isset($opcoes['apagar-migrados'])) {
    // --com-testes: também os chamados de teste do piloto, só os criados antes do go-live
    $ids = $db->query("SELECT id FROM chamados WHERE origem = 'movidesk'"
        . (isset($opcoes['com-testes']) ? " OR criado_em < '2027-01-01'" : ''))->fetchAll(PDO::FETCH_COLUMN);
    msg(count($ids) . (isset($opcoes['com-testes']) ? ' chamados migrados e de teste a apagar.' : ' chamados migrados a apagar.'));
    if (!$ids) exit(0);
    $in = implode(',', array_map('intval', $ids));
    $arquivos = $db->query("SELECT an.arquivo FROM anexos an JOIN chamado_acoes ac ON ac.id = an.acao_id WHERE ac.chamado_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN);
    $db->beginTransaction();
    $db->exec("DELETE FROM fila_email WHERE chamado_id IN ($in)");
    $db->exec("UPDATE emails_recebidos SET chamado_id = NULL, acao_id = NULL WHERE chamado_id IN ($in)");
    $db->exec("DELETE FROM aprovacoes_resolucao WHERE chamado_id IN ($in)");
    $db->exec("DELETE FROM chamado_historico WHERE chamado_id IN ($in)");
    $db->exec("DELETE FROM apontamentos WHERE chamado_id IN ($in)");
    $db->exec("DELETE an FROM anexos an JOIN chamado_acoes ac ON ac.id = an.acao_id WHERE ac.chamado_id IN ($in)");
    $db->exec("DELETE FROM chamado_acoes WHERE chamado_id IN ($in)");
    $db->exec("DELETE FROM chamado_copias WHERE chamado_id IN ($in)");
    $db->exec("DELETE FROM chamados WHERE id IN ($in)");
    $db->commit();
    foreach ($arquivos as $a) @unlink(caminho_anexo($a));
    // Devolve a numeração ao maior chamado que sobrou (o MySQL não aceita abaixo disso)
    $db->exec('ALTER TABLE chamados AUTO_INCREMENT = 1');
    msg('Apagados ' . count($ids) . ' chamados e ' . count($arquivos) . ' arquivos. Pessoas e cadastros ficam.');
    exit(0);
}

// ---------------------------------------------------------------- último chamado de cada cliente (HD-06)
// Só data: não cria usuário nem chamado. Liga pelo e-mail e, se faltar, pelo id do Movidesk.
if (isset($opcoes['ultimos-chamados'])) {
    $desde = gmdate('Y-m-d\TH:i:s\Z', strtotime('-6 months'));
    $porEmail = []; $porMvd = []; $total = 0;
    for ($skip = 0; ; $skip += 1000) {
        $lote = mvd_get('tickets', ['$select' => 'id,createdDate', '$filter' => "createdDate ge $desde",
            '$expand' => 'clients($select=id,email)', '$top' => 1000, '$skip' => $skip]);
        foreach ($lote as $t) {
            $total++;
            $dia = substr((string) data_local($t['createdDate']), 0, 10);
            foreach ($t['clients'] ?? [] as $c) {
                $e = strtolower(trim((string) ($c['email'] ?? '')));
                if ($e !== '') $porEmail[$e] = max($porEmail[$e] ?? '', $dia);
                $porMvd[(string) $c['id']] = max($porMvd[(string) $c['id']] ?? '', $dia);
            }
        }
        if (count($lote) < 1000) break;
    }
    $up = $db->prepare("UPDATE usuarios SET ultimo_chamado_em = ? WHERE id = ? AND (ultimo_chamado_em IS NULL OR ultimo_chamado_em < ?)");
    $n = 0;
    foreach ($db->query("SELECT id, LOWER(email) AS email, movidesk_id FROM usuarios WHERE tipo = 'cliente'") as $u) {
        $dia = max($porEmail[$u['email']] ?? '', $porMvd[(string) $u['movidesk_id']] ?? '');
        if ($dia === '') continue;
        $up->execute([$dia, $u['id'], $dia]);
        $n++;
    }
    msg("$total chamados do Movidesk desde $desde; $n clientes do helpdesk com chamado nesse período.");
    exit(0);
}

msg($GRAVAR ? 'GRAVANDO no banco ' . DB_NAME : 'SIMULAÇÃO: nada será gravado (use --gravar para gravar)');

// ---------------------------------------------------------------- 1. pessoas e cadastros
msg('Lendo pessoas do Movidesk...');
$pessoas = [];
for ($skip = 0; ; $skip += 1000) {
    $lote = mvd_get('persons', ['$select' => 'id,businessName,isActive,personType,profileType,accessProfile',
        '$expand' => 'emails,relationships', '$top' => 1000, '$skip' => $skip]);
    foreach ($lote as $p) $pessoas[(string) $p['id']] = $p;
    if (count($lote) < 1000) break;
}
msg(count($pessoas) . ' pessoas, organizações e departamentos no Movidesk.');

function email_principal(array $p): string
{
    $lista = $p['emails'] ?? [];
    usort($lista, fn($a, $b) => (int) !empty($b['isDefault']) <=> (int) !empty($a['isDefault']));
    return strtolower(trim((string) ($lista[0]['email'] ?? '')));
}

// Empresas: por movidesk_id, pelo nome ou pelo apelido
$empresas = $db->query('SELECT id, nome, movidesk_id FROM empresas')->fetchAll();
$empPorNome = [];
foreach ($empresas as $e) $empPorNome[normalizar($e['nome'])] = $e;
$mapaEmpresa = []; // id da organização no Movidesk => id da empresa
foreach ($pessoas as $p) {
    if ((int) $p['personType'] !== 2) continue;
    $achada = null;
    foreach ($empresas as $e) if ((string) $e['movidesk_id'] === (string) $p['id']) $achada = $e;
    $n = normalizar($p['businessName']);
    $achada = $achada ?? ($empPorNome[$n] ?? $empPorNome[MVD_EMPRESA_APELIDOS[$n] ?? ''] ?? null);
    if (!$achada) {
        if ($p['isActive']) aviso("Organização sem empresa no helpdesk: {$p['businessName']} (Movidesk {$p['id']})");
        continue;
    }
    $mapaEmpresa[(string) $p['id']] = (int) $achada['id'];
    if ($GRAVAR && (string) $achada['movidesk_id'] !== (string) $p['id']) {
        $db->prepare('UPDATE empresas SET movidesk_id = ? WHERE id = ?')->execute([$p['id'], $achada['id']]);
    }
}
$nomeOrgParaEmpresa = []; // nome normalizado da organização => id da empresa
foreach ($mapaEmpresa as $orgId => $empId) $nomeOrgParaEmpresa[normalizar($pessoas[$orgId]['businessName'])] = $empId;

// Departamentos: no Movidesk são pessoas do tipo 4, e o vínculo da pessoa vem como "Empresa/Departamento"
$deps = $db->query('SELECT id, empresa_id, nome FROM departamentos')->fetchAll();
$depPorChave = [];
foreach ($deps as $d) $depPorChave[$d['empresa_id'] . '|' . normalizar($d['nome'])] = (int) $d['id'];
$depsFaltando = [];
function departamento_de(string $empresaNome, string $depNome, int $empresaId): ?int
{
    global $depPorChave, $depsFaltando;
    $id = $depPorChave[$empresaId . '|' . normalizar($depNome)] ?? null;
    if (!$id) $depsFaltando["$empresaNome / $depNome"] = true;
    return $id;
}

/** [empresa_id, departamento_id] de uma pessoa pelos vínculos dela no Movidesk. */
function vinculo_pessoa(array $p): array
{
    global $mapaEmpresa, $nomeOrgParaEmpresa, $empPorNome, $contagem;
    $empresa = null; $depsDaPessoa = [];
    foreach ($p['relationships'] ?? [] as $r) {
        $partes = explode('/', (string) $r['name'], 2);
        $emp = $mapaEmpresa[(string) $r['id']] ?? $nomeOrgParaEmpresa[normalizar($partes[0])] ?? null;
        if (!$emp) continue;
        $empresa = $empresa ?? $emp;
        if (isset($partes[1]) && $emp === $empresa) $depsDaPessoa[] = [$partes[0], $partes[1]];
    }
    if (!$empresa) {
        // Sem organização no Movidesk: pelo domínio do e-mail, sem departamento (o Felipe completa à mão)
        $email = email_principal($p);
        $dominio = $email ? substr(strrchr($email, '@'), 1) : '';
        $alvo = MVD_DOMINIO_EMPRESA[$dominio] ?? null;
        if ($alvo && isset($empPorNome[$alvo])) {
            $contagem['clientes_por_dominio'] = ($contagem['clientes_por_dominio'] ?? 0) + 1;
            return [(int) $empPorNome[$alvo]['id'], null];
        }
        return [null, null];
    }
    $dep = (count($depsDaPessoa) === 1) ? departamento_de($depsDaPessoa[0][0], $depsDaPessoa[0][1], $empresa) : null;
    return [$empresa, $dep];
}

// Usuários
$usuarios = $db->query('SELECT id, tipo, email, movidesk_id, empresa_id FROM usuarios')->fetchAll();
$usuPorEmail = []; $usuPorMvd = [];
foreach ($usuarios as $u) { $usuPorEmail[strtolower($u['email'])] = $u; if ($u['movidesk_id']) $usuPorMvd[(string) $u['movidesk_id']] = $u; }
$contagem = ['usuarios_novos' => 0, 'usuarios_ligados' => 0, 'clientes_sem_empresa' => 0];
$simId = -1; // ids negativos para usuários que seriam criados na simulação

/**
 * Usuário do helpdesk para a pessoa do Movidesk; cria cliente se $criar. Equipe nunca é criada.
 * Pessoa inativa só é criada como solicitante de chamado aberto, e entra bloqueada.
 */
function usuario_da_pessoa(string $mvdId, bool $criar): ?int
{
    global $pessoas, $usuPorEmail, $usuPorMvd, $db, $GRAVAR, $contagem, $simId;
    if (isset($usuPorMvd[$mvdId])) return (int) $usuPorMvd[$mvdId]['id'];
    $p = $pessoas[$mvdId] ?? null;
    if (!$p) return null;
    $email = email_principal($p);
    if ($email && isset($usuPorEmail[$email])) {
        $u = $usuPorEmail[$email];
        if ($GRAVAR && !$u['movidesk_id']) $db->prepare('UPDATE usuarios SET movidesk_id = ? WHERE id = ?')->execute([$mvdId, $u['id']]);
        $usuPorMvd[$mvdId] = $u;
        $contagem['usuarios_ligados']++;
        return (int) $u['id'];
    }
    if (!$criar || (int) $p['profileType'] !== 2 || !$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
    [$empresa, $dep] = vinculo_pessoa($p);
    if (!$empresa) { $contagem['clientes_sem_empresa']++; return null; }
    $gestao = in_array($p['accessProfile'] ?? '', MVD_PERFIS_GESTAO, true) ? 1 : 0;
    $status = $p['isActive'] ? 'ativo' : 'bloqueado';
    // Sem nome no Movidesk ("Unknown"): fica o e-mail, que o Felipe pode trocar depois
    $nome = trim((string) $p['businessName']);
    if ($nome === '' || strcasecmp($nome, 'Unknown') === 0) $nome = $email;
    if ($GRAVAR) {
        $db->prepare("INSERT INTO usuarios (tipo, empresa_id, departamento_id, nome, email, senha_hash, ve_chamados_empresa, status, movidesk_id)
                      VALUES ('cliente',?,?,?,?,NULL,?,?,?)")
           ->execute([$empresa, $dep, mb_substr($nome, 0, 150), $email, $gestao, $status, $mvdId]);
        $id = (int) $db->lastInsertId();
    } else {
        $id = $simId--;
    }
    $u = ['id' => $id, 'tipo' => 'cliente', 'email' => $email, 'movidesk_id' => $mvdId, 'empresa_id' => $empresa];
    $usuPorEmail[$email] = $u; $usuPorMvd[$mvdId] = $u;
    $contagem['usuarios_novos']++;
    return $id;
}

foreach ($pessoas as $id => $p) {
    if ((int) $p['personType'] === 1 && (int) $p['profileType'] === 2 && $p['isActive']) usuario_da_pessoa((string) $id, true);
}
msg("Clientes ativos: {$contagem['usuarios_novos']} novos (" . ($contagem['clientes_por_dominio'] ?? 0) . " pela empresa do domínio do e-mail), {$contagem['usuarios_ligados']} já existiam, {$contagem['clientes_sem_empresa']} sem empresa no helpdesk (não migrados).");

// Cadastros da classificação, pelo nome
$servicos = []; foreach ($db->query('SELECT id, nome FROM servicos') as $r) $servicos[normalizar($r['nome'])] = (int) $r['id'];
$categorias = []; foreach ($db->query('SELECT id, nome FROM categorias') as $r) $categorias[normalizar($r['nome'])] = (int) $r['id'];
$tiposHora = []; foreach ($db->query('SELECT id, nome FROM tipos_hora') as $r) $tiposHora[normalizar($r['nome'])] = (int) $r['id'];
$faltando = ['servico' => [], 'categoria' => [], 'tipo_hora' => [], 'equipe' => []];
const URGENCIA_MVD = ['baixa' => 'baixa', 'media' => 'media', 'alta' => 'alta', 'urgente' => 'urgente'];

/** Usuário da equipe pelo e-mail (consultor ou admin já cadastrado). */
function usuario_equipe(?array $p): ?int
{
    global $usuPorEmail, $faltando;
    if (!$p) return null;
    $email = strtolower((string) ($p['email'] ?? ''));
    $u = $usuPorEmail[$email] ?? null;
    if ($u && $u['tipo'] !== 'cliente') return (int) $u['id'];
    $faltando['equipe'][($p['businessName'] ?? '?') . " <$email>"] = true;
    return null;
}

// ---------------------------------------------------------------- 2. chamados abertos
$SELECT = 'id,type,subject,category,urgency,status,baseStatus,justification,origin,createdDate,serviceFirstLevel,ownerTeam,lastActionDate,cc';
$EXPAND = 'owner,clients($expand=organization),actions($select=id,type,origin,description,status,justification,createdDate,isDeleted;$expand=timeAppointments($expand=createdBy),attachments,createdBy),statusHistories';
$FILTRO = "baseStatus eq 'New' or baseStatus eq 'InAttendance' or baseStatus eq 'Stopped'";

$chamadosMvd = [];
if ($SO_CHAMADOS) {
    foreach ($SO_CHAMADOS as $id) {
        $t = mvd_get('tickets', ['id' => $id, '$select' => $SELECT, '$expand' => $EXPAND]);
        if (!empty($t['id'])) $chamadosMvd[(int) $t['id']] = $t; else aviso("#$id não encontrado no Movidesk");
    }
} else {
    msg('Lendo chamados abertos (recentes)...');
    for ($skip = 0; $skip < 2000; $skip += 10) {
        $lote = mvd_get('tickets', ['$select' => $SELECT, '$expand' => $EXPAND, '$filter' => $FILTRO, '$orderby' => 'id', '$top' => 10, '$skip' => $skip]);
        foreach ($lote as $t) $chamadosMvd[(int) $t['id']] = $t;
        if (count($lote) < 10) break;
    }
    msg('Lendo chamados abertos sem movimento recente...');
    $antigos = mvd_get('tickets/past', ['$select' => 'id', '$filter' => $FILTRO, '$top' => 1000]);
    foreach ($antigos as $a) {
        if (isset($chamadosMvd[(int) $a['id']])) continue;
        $t = mvd_get('tickets', ['id' => $a['id'], '$select' => $SELECT, '$expand' => $EXPAND]);
        if (!empty($t['id'])) $chamadosMvd[(int) $t['id']] = $t;
    }
}
ksort($chamadosMvd);
$limite = date('Y-m-d H:i:s', strtotime('-' . MVD_IDADE_MAX_DIAS . ' days'));
msg(count($chamadosMvd) . ' chamados abertos no Movidesk.');

$res = ['migrados' => 0, 'ja_migrados' => 0, 'antigos' => [], 'erros' => [], 'acoes' => 0, 'apontamentos' => 0, 'anexos' => 0, 'imagens' => 0, 'anexos_falha' => []];

foreach ($chamadosMvd as $num => $t) {
    $criado = data_local($t['createdDate']);
    if (!in_array($t['baseStatus'], ['New', 'InAttendance', 'Stopped'], true)) { aviso("#$num não está aberto ({$t['status']}): pulado"); continue; }
    if ($criado < $limite) { $res['antigos'][] = "#$num ({$t['status']}, criado em " . substr($criado, 0, 10) . ')'; continue; }
    // A Hostgator derruba conexão parada: cada chamado abre a sua (e outra depois de falar com a API)
    $db = conectar();
    $existe = $db->prepare('SELECT origem FROM chamados WHERE id = ?');
    $existe->execute([$num]);
    $origem = $existe->fetchColumn();
    if ($origem === 'movidesk') { $res['ja_migrados']++; continue; }
    if ($origem !== false) { $res['erros'][] = "#$num: já existe um chamado do helpdesk com esse número (origem $origem)"; continue; }

    $arquivosGravados = [];
    try {
        // Solicitante, empresa e departamento
        $cli = $t['clients'][0] ?? null;
        if (!$cli) throw new RuntimeException('sem cliente');
        $solicitante = usuario_da_pessoa((string) $cli['id'], true);
        if (!$solicitante) throw new RuntimeException("solicitante {$cli['businessName']} não pôde ser ligado (sem e-mail ou sem empresa)");
        $empresaId = (int) ($usuPorMvd[(string) $cli['id']]['empresa_id'] ?? 0);
        $org = $cli['organization'] ?? null;
        $departamentoId = null;
        if ($org && (int) $org['personType'] === 4) {
            $nomeEmpresa = '';
            foreach ($mapaEmpresa as $oid => $eid) if ($eid === $empresaId) $nomeEmpresa = $pessoas[$oid]['businessName'];
            $departamentoId = departamento_de($nomeEmpresa, $org['businessName'], $empresaId);
        } elseif ($org && isset($mapaEmpresa[(string) $org['id']])) {
            $empresaId = $mapaEmpresa[(string) $org['id']];
        }
        if (!$empresaId) throw new RuntimeException('empresa não identificada');

        // Classificação
        $servico = null;
        if ($t['serviceFirstLevel']) {
            $servico = $servicos[normalizar($t['serviceFirstLevel'])] ?? null;
            if (!$servico) $faltando['servico'][$t['serviceFirstLevel']] = true;
        }
        $categoria = null;
        if ($t['category']) {
            $categoria = $categorias[normalizar($t['category'])] ?? null;
            if (!$categoria) $faltando['categoria'][$t['category']] = true;
        }
        $urgencia = URGENCIA_MVD[normalizar($t['urgency'])] ?? null;
        $responsavel = usuario_equipe($t['owner'] ?? null);

        // Status (decisões de 15/12/2026)
        $justificativa = null;
        if ($t['baseStatus'] === 'New') $status = 'novo';
        elseif ($t['baseStatus'] === 'InAttendance') $status = 'em_atendimento';
        elseif (normalizar($t['justification']) === 'retorno do cliente') { $status = 'aguardando'; $justificativa = 'retorno_cliente'; }
        elseif (stripos((string) $t['justification'], 'totvs') !== false) { $status = 'aguardando'; $justificativa = 'chamado_totvs'; }
        else $status = 'em_atendimento';

        $copias = [];
        foreach (preg_split('/[\s,;]+/', (string) $t['cc'], -1, PREG_SPLIT_NO_EMPTY) as $e) {
            $e = strtolower($e);
            if (filter_var($e, FILTER_VALIDATE_EMAIL)) $copias[$e] = true;
        }

        // ---- Etapa 1: tudo o que vem do Movidesk (API e downloads), sem banco aberto
        $htmlAcoes = [];
        if ($GRAVAR) {
            $h = mvd_get('tickets/htmldescription', ['id' => $num]);
            foreach (isset($h['id']) ? [$h] : $h as $a) if (isset($a['id'])) $htmlAcoes[(int) $a['id']] = (string) ($a['description'] ?? '');
        }
        $acoes = $t['actions'] ?? [];
        usort($acoes, fn($a, $b) => $a['id'] <=> $b['id']);
        $preparadas = [];
        foreach ($acoes as $a) {
            if (!empty($a['isDeleted'])) continue;
            $autorP = $a['createdBy'] ?? null;
            $autor = null;
            if ($autorP) {
                $autor = (int) $autorP['profileType'] === 2 ? usuario_da_pessoa((string) $autorP['id'], false) : usuario_equipe($autorP);
                if ($autor !== null && $autor < 0) $autor = null;
            }
            $html = $htmlAcoes[(int) $a['id']] ?? '';
            // Com o HTML do Movidesk: HTML limpo. Sem ele (simulação): texto simples da API.
            [$texto, $imagens] = $html !== '' ? html_seguro($html) : [texto_para_html(trim((string) $a['description'])), []];
            $anexosMvd = $a['attachments'] ?? [];
            $apontMvd = $a['timeAppointments'] ?? [];
            if (trim(strip_tags($texto)) === '' && !$anexosMvd && !$apontMvd && !$imagens) continue;
            $res['acoes']++;
            $res['anexos'] += count($anexosMvd);
            $res['apontamentos'] += count($apontMvd);

            $apontamentos = [];
            foreach ($apontMvd as $ap) {
                $nt = normalizar($ap['workTypeName'] ?? '');
                $tipo = $tiposHora[$nt] ?? $tiposHora[MVD_TIPO_HORA_APELIDOS[$nt] ?? ''] ?? null;
                if (!$tipo) $faltando['tipo_hora'][$ap['workTypeName'] ?? '(vazio)'] = true;
                $consultor = usuario_equipe($ap['createdBy'] ?? null);
                if ($GRAVAR && (!$tipo || !$consultor)) throw new RuntimeException("apontamento {$ap['id']} sem tipo de hora ou consultor no helpdesk");
                [$hh, $mm] = array_map('intval', explode(':', (string) $ap['workTime']));
                $apontamentos[] = [$consultor, substr((string) $ap['date'], 0, 10), $ap['periodStart'] ?: null, $ap['periodEnd'] ?: null, $hh * 60 + $mm, $tipo, (string) $ap['id']];
            }
            if (!$GRAVAR) continue;

            // Imagens coladas: [posição no texto, conteúdo ou null se não baixou]
            $imgs = [];
            foreach ($imagens as $i => [$src, $pequena, $largura]) {
                if ($pequena || !url_do_movidesk($src)) { $imgs[$i] = false; continue; }
                if (preg_match('#^https://s3\.amazonaws\.com/movidesk-files/([0-9A-Fa-f]+)#', $src, $k)) $src = MVD_STORAGE . $k[1];
                $conteudo = baixar_url($src);
                if ($conteudo === null) { $res['anexos_falha'][] = "#$num ação {$a['id']}: imagem colada não baixou"; $imgs[$i] = null; continue; }
                $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($conteudo);
                $dim = @getimagesizefromstring($conteudo);
                $logo = $dim && $dim[0] <= MVD_IMAGEM_MAX_PX && $dim[1] <= MVD_IMAGEM_MAX_PX;
                $imgs[$i] = (!$logo && isset(MVD_EXT_IMAGEM[$mime])) ? [$conteudo, MVD_EXT_IMAGEM[$mime], $largura] : false;
            }
            $arquivos = [];
            foreach ($anexosMvd as $an) {
                $conteudo = baixar_url(MVD_API . '/storage/download?' . http_build_query(['token' => mvd_token(), 'id' => $an['path']]));
                if ($conteudo === null) { $res['anexos_falha'][] = "#$num: {$an['fileName']}"; continue; }
                $arquivos[] = [(string) $an['fileName'], $conteudo];
            }
            $preparadas[] = ['mvd' => $a, 'autor' => $autor, 'autorNome' => $autorP['businessName'] ?? 'Movidesk', 'texto' => $texto,
                             'imgs' => $imgs, 'arquivos' => $arquivos, 'apontamentos' => $apontamentos,
                             'quando' => data_local($a['createdDate']) ?? $criado];
        }

        // ---- Etapa 2: grava tudo numa transação curta, com conexão nova
        if ($GRAVAR) {
            $db = conectar();
            $db->beginTransaction();
            // aguardando_desde = agora: o prazo de "sem interação" começa na migração, para nenhum chamado ser resolvido sozinho na virada
            $db->prepare("INSERT INTO chamados (id, empresa_id, departamento_id, solicitante_id, assunto, servico_id, categoria_id, urgencia,
                          status, justificativa, responsavel_id, token_resposta, aguardando_desde, ultima_acao_em, origem, criado_em)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'movidesk', ?)")
               ->execute([$num, $empresaId, $departamentoId, $solicitante, mb_substr(trim((string) $t['subject']) ?: '(sem assunto)', 0, 255),
                          $servico, $categoria, $urgencia, $status, $justificativa, $responsavel, novo_token_resposta(),
                          $status === 'aguardando' ? date('Y-m-d H:i:s') : null, data_local($t['lastActionDate']) ?? $criado, $criado]);
            foreach (array_keys($copias) as $e) {
                $db->prepare('INSERT INTO chamado_copias (chamado_id, email, usuario_id) VALUES (?,?,?)')
                   ->execute([$num, $e, isset($usuPorEmail[$e]) && (int) $usuPorEmail[$e]['id'] > 0 ? (int) $usuPorEmail[$e]['id'] : null]);
            }
            foreach ($preparadas as $p) {
                $a = $p['mvd'];
                $db->prepare("INSERT INTO chamado_acoes (chamado_id, autor_id, publica, texto_html, origem, movidesk_id, criado_em) VALUES (?,?,?,'','movidesk',?,?)")
                   ->execute([$num, $p['autor'], (int) $a['type'] === 1 ? 0 : 1, $num . '/' . $a['id'], $p['quando']]);
                $acaoId = (int) $db->lastInsertId();
                $mes = substr($p['quando'], 0, 7);
                // Imagem colada vira imagem em linha, com a marca [imagem-<ação>-N.ext] no texto (como no e-mail)
                $n = 0; $troca = [];
                foreach ($p['imgs'] as $i => $img) {
                    $troca["@@IMG$i@@"] = $img === null ? '[imagem não migrada]' : '';
                    if (!$img) continue;
                    $nome = 'imagem-' . $acaoId . '-' . (++$n) . '.' . $img[1];
                    gravar_arquivo_migrado($db, $acaoId, $nome, $img[0], 1, $mes, $arquivosGravados);
                    // Com a largura do Movidesk, a imagem não passa dela; sem, ocupa até a largura do texto
                    $troca["@@IMG$i@@"] = $img[2] ? "<br><span class=\"img-largura\" style=\"display:inline-block;max-width:{$img[2]}px\">[$nome]</span><br>" : "<br>[$nome]<br>";
                    $res['imagens']++;
                }
                $texto = trim(strtr($p['texto'], $troca));
                $cab = $p['autor'] ? '' : '<p><em>' . htmlspecialchars($p['autorNome'] . ' (Movidesk)', ENT_QUOTES, 'UTF-8') . '</em></p>';
                $db->prepare('UPDATE chamado_acoes SET texto_html = ? WHERE id = ?')
                   ->execute([$cab . (trim(strip_tags($texto)) !== '' || str_contains($texto, '[imagem-') ? $texto : '<p>(sem texto, só anexos)</p>'), $acaoId]);
                foreach ($p['arquivos'] as [$nome, $conteudo]) gravar_arquivo_migrado($db, $acaoId, $nome, $conteudo, 0, $mes, $arquivosGravados);
                foreach ($p['apontamentos'] as $ap) {
                    $db->prepare('INSERT INTO apontamentos (chamado_id, acao_id, consultor_id, data, inicio, fim, minutos, tipo_hora_id, movidesk_id, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?)')
                       ->execute([$num, $acaoId, $ap[0], $ap[1], $ap[2], $ap[3], $ap[4], $ap[5], $ap[6], $p['quando']]);
                }
            }

            // Histórico de status, com os nomes do Movidesk
            $anterior = null;
            foreach ($t['statusHistories'] ?? [] as $sh) {
                $rot = $sh['status'] . ($sh['justification'] ? ' » ' . $sh['justification'] : '');
                $db->prepare("INSERT INTO chamado_historico (chamado_id, campo, valor_anterior, valor_novo, autor_id, motivo, criado_em) VALUES (?, 'status', ?, ?, NULL, 'No Movidesk', ?)")
                   ->execute([$num, $anterior, mb_substr($rot, 0, 150), data_local($sh['changedDate'])]);
                $anterior = mb_substr($rot, 0, 150);
            }
            $db->prepare("INSERT INTO chamado_historico (chamado_id, campo, valor_anterior, valor_novo, autor_id, motivo) VALUES (?, 'status', ?, ?, NULL, 'Migrado do Movidesk')")
               ->execute([$num, $anterior, rotulo_status($status, $justificativa)]);
            $db->commit();
        }
        $res['migrados']++;
        msg(($GRAVAR ? 'migrado' : 'ok') . " #$num " . rotulo_status($status, $justificativa) . ' · ' . mb_substr((string) $t['subject'], 0, 60));
    } catch (Throwable $ex) {
        if ($db->inTransaction()) $db->rollBack();
        foreach ($arquivosGravados as $f) @unlink($f);
        $res['erros'][] = "#$num: " . $ex->getMessage();
        msg("ERRO #$num: " . $ex->getMessage());
    }
}

// ---------------------------------------------------------------- relatório
echo PHP_EOL . '==== ' . ($GRAVAR ? 'RESULTADO' : 'SIMULAÇÃO') . ' ====' . PHP_EOL;
echo ($GRAVAR ? 'Migrados: ' : 'Seriam migrados: ') . $res['migrados'] . " chamados ({$res['acoes']} ações, {$res['apontamentos']} apontamentos, {$res['anexos']} anexos"
    . ($GRAVAR ? ", {$res['imagens']} imagens coladas" : '') . ')' . PHP_EOL;
echo "Já migrados antes (pulados): {$res['ja_migrados']}" . PHP_EOL;
echo "Clientes: {$contagem['usuarios_novos']} " . ($GRAVAR ? 'criados' : 'seriam criados') . ", {$contagem['usuarios_ligados']} ligados a usuários existentes" . PHP_EOL;
$listas = [
    'Criados há mais de um ano (não migrados)' => $res['antigos'],
    'Serviços sem cadastro no helpdesk (ficam sem serviço)' => array_keys($faltando['servico']),
    'Categorias sem cadastro (ficam sem categoria)' => array_keys($faltando['categoria']),
    'Tipos de hora sem cadastro (o chamado não migra)' => array_keys($faltando['tipo_hora']),
    'Equipe Newsiga sem usuário no helpdesk (responsável ou consultor)' => array_keys($faltando['equipe']),
    'Departamentos sem cadastro (ficam sem departamento)' => array_keys($depsFaltando),
    'Anexos que não baixaram' => $res['anexos_falha'],
    'Erros (chamado não migrado)' => $res['erros'],
    'Avisos' => $avisos,
];
foreach ($listas as $titulo => $itens) {
    if (!$itens) continue;
    echo PHP_EOL . $titulo . ' (' . count($itens) . '):' . PHP_EOL;
    foreach ($itens as $i) echo '  - ' . $i . PHP_EOL;
}
exit($res['erros'] ? 1 : 0);
