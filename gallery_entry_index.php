<?php
/**
 * gallery.php — single-file JPEG thumbnail gallery with a lightbox viewer.
 *
 * Requirements: PHP >= 7.4 with ext-gd (JPEG support). ext-exif is optional
 * (used to apply camera orientation to thumbnails).
 *
 * Routes, all served by this file:
 *   gallery.php               -> HTML grid of thumbnails
 *   gallery.php?thumb=<rel>   -> generated (disk-cached) thumbnail
 *   gallery.php?img=<rel>     -> original image
 */
declare(strict_types=1);

// ------------------------------------------------------------ configuration
const IMAGE_DIR     = __DIR__;  // directory to scan; may lie outside the web root
const RECURSIVE     = false;    // true = include subdirectories
const THUMB_SIZE    = 600;     // thumbnail edge in px (square, centre-cropped)
const THUMB_QUALITY = 80;       // JPEG quality of thumbnails (0-100)
define('CACHE_DIR', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gallery_thumbs_' . getmyuid());

// ------------------------------------------------------------------ helpers
function base_dir(): string
{
    static $base = null;
    if ($base === null) {
        $base = realpath(IMAGE_DIR);
        if ($base === false || !is_dir($base)) {
            http_response_code(500);
            exit('IMAGE_DIR does not exist or is not a directory.');
        }
    }
    return $base;
}

function is_jpeg_name(string $name): bool
{
    return (bool) preg_match('/\.(jpe?g|jpe|jfif)$/i', $name);
}

/** Map a client-supplied relative path to an absolute path inside IMAGE_DIR, or null. */
function resolve_path($rel): ?string
{
    if (!is_string($rel) || $rel === '' || strpos($rel, "\0") !== false) {
        return null;
    }
    $base = base_dir();
    // realpath() collapses "../" and resolves symlinks; the prefix check then
    // rejects anything that ends up outside IMAGE_DIR (path traversal).
    $abs = realpath($base . DIRECTORY_SEPARATOR . $rel);
    if ($abs === false || strpos($abs, $base . DIRECTORY_SEPARATOR) !== 0) {
        return null;
    }
    if (!RECURSIVE && dirname($abs) !== $base) {
        return null;
    }
    return (is_file($abs) && is_jpeg_name($abs)) ? $abs : null;
}

/** @return array<string,int> relative path (forward slashes) => mtime, natural-sorted */
function list_jpegs(): array
{
    $base = base_dir();
    $iter = RECURSIVE
        ? new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY,
            RecursiveIteratorIterator::CATCH_GET_CHILD) // skip unreadable subdirectories
        : new FilesystemIterator($base, FilesystemIterator::SKIP_DOTS);

    $files = [];
    foreach ($iter as $f) {
        /** @var SplFileInfo $f */
        if ($f->isFile() && is_jpeg_name($f->getFilename())) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
            $files[$rel] = $f->getMTime();
        }
    }
    uksort($files, 'strnatcasecmp');
    return $files;
}

/** Decode, orient, centre-crop and downscale; returns JPEG bytes or null on failure. */
function make_thumb(string $abs): ?string
{
    if (!function_exists('imagecreatefromjpeg')) {
        return null;
    }
    // Decode one image at a time; the lock is released when $lock goes out of scope.
    if ($lock = @fopen(__FILE__, 'r')) {
        flock($lock, LOCK_EX);
    }
    @ini_set('memory_limit', '512M'); // GD holds the full decoded bitmap (~4-5 bytes/pixel)
    $src = @imagecreatefromjpeg($abs);
    if ($src === false) {
        return null;
    }

    // EXIF Orientation: cameras store pixels unrotated and record the required
    // correction in this tag. GD ignores it, so apply it before cropping.
    if (function_exists('exif_read_data')) {
        $exif = @exif_read_data($abs);
        $o = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        if (in_array($o, [2, 5, 7], true)) {
            imageflip($src, IMG_FLIP_HORIZONTAL);
        }
        if ($o === 4) {
            imageflip($src, IMG_FLIP_VERTICAL);
        }
        $angle = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$o] ?? 0; // counter-clockwise
        if ($angle !== 0 && ($rot = imagerotate($src, $angle, 0)) !== false) {
            $src = $rot;
        }
    }

    $w = imagesx($src);
    $h = imagesy($src);
    $side = min($w, $h); // centre square crop
    $dst = imagecreatetruecolor(THUMB_SIZE, THUMB_SIZE);
    imagecopyresampled($dst, $src, 0, 0,
        intdiv($w - $side, 2), intdiv($h - $side, 2),
        THUMB_SIZE, THUMB_SIZE, $side, $side);

    ob_start();
    imagejpeg($dst, null, THUMB_QUALITY);
    return (string) ob_get_clean();
}

function send_original(string $abs): void
{
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($abs));
    readfile($abs);
}

function send_thumb(string $abs): void
{
    $key    = md5($abs . '|' . filemtime($abs) . '|' . filesize($abs) . '|' . THUMB_SIZE . '|' . THUMB_QUALITY);
    $cached = CACHE_DIR . DIRECTORY_SEPARATOR . $key . '.jpg';

    if (!is_dir(CACHE_DIR)) {
        @mkdir(CACHE_DIR, 0700, true);
    }
    // The temp directory is shared: use the cache only if this PHP user owns it.
    $cacheOk = function_exists('posix_geteuid') && !is_link(CACHE_DIR)
        && @fileowner(CACHE_DIR) === posix_geteuid();

    $data = $cacheOk && is_file($cached) ? file_get_contents($cached) : false;
    if ($data === false) {
        $data = make_thumb($abs);
        if ($data === null) { // no GD, or a file GD cannot decode: serve the original
            send_original($abs);
            return;
        }
        if ($cacheOk) {
            @file_put_contents($cached, $data, LOCK_EX); // best effort; works without cache too
        }
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . strlen($data));
    echo $data;
}

// ------------------------------------------------------------ image routes
if (isset($_GET['img']) || isset($_GET['thumb'])) {
    $isThumb = isset($_GET['thumb']);
    $abs = resolve_path($isThumb ? $_GET['thumb'] : $_GET['img']);
    if ($abs === null) {
        http_response_code(404);
        exit('Not found');
    }
    header('X-Content-Type-Options: nosniff');
    // URLs carry &v=<mtime>, so a modified file gets a new URL: safe to cache long.
    header('Cache-Control: private, max-age=31536000, immutable');
    if ($isThumb) {
        send_thumb($abs);
    } else {
        send_original($abs);
    }
    exit;
}

// -------------------------------------------------------------------- page
$files = list_jpegs();
$n     = count($files);
// Folder name format: "yyyy-mm-dd [label] Some_title" (as parsed by the blog's index.php)
$name   = basename(base_dir());
$date   = preg_match('/\d{4}-\d\d-\d\d/', $name, $m) ? $m[0] : '';
preg_match_all('/\[(.*?)\]/', $name, $m);
$labels = $m[1];
$title  = trim(str_replace([$date, '_'], ['', ' '], preg_replace('/\[.*?\]/', '', $name))) ?: $name;
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($title) ?> · <?= $n ?> JPEGs</title>
<link rel="stylesheet" type="text/css" href="../../style.css">
<script src="../../actions.js"></script>
<style>
  header, .empty { padding: 0 16px; }
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(240px, 100%), 1fr));
          gap: 8px; padding: 0 16px 16px; }
  .grid a { display: block; aspect-ratio: 1 / 1; overflow: hidden; background: #ececec; border-radius: 4px; }
  .grid img { display: block; width: 100%; height: 100%; object-fit: cover; transition: transform .15s; }
  .grid a:hover img, .grid a:focus-visible img { transform: scale(1.05); }
  #lb { position: fixed; inset: 0; z-index: 10; display: none; align-items: center;
        justify-content: center; background: rgba(0,0,0,.92); }
  #lb.open { display: flex; }
  #lb img { max-width: 94vw; max-height: 88vh; object-fit: contain; box-shadow: 0 0 40px #000; }
  #lb button { position: absolute; padding: 12px 18px; border: 0; background: none; color: #fff;
               font-size: 42px; line-height: 1; cursor: pointer; opacity: .6; }
  #lb button:hover { opacity: 1; }
  #lb-prev { left: 0;  top: 50%; transform: translateY(-50%); }
  #lb-next { right: 0; top: 50%; transform: translateY(-50%); }
  #lb-close { right: 0; top: 0; }
  #lb-cap { position: absolute; bottom: 12px; left: 0; right: 0; text-align: center; color: #aaa; }
</style>
</head>
<body>
<a href="../../" class="logoLink" aria-label="Main page"></a>
<aside><a href="../../" class="returnBtn"></a></aside>
<header>
<h1><?= $h($title) ?></h1>
<p><?= $date === '' ? '' : $date . ' · ' ?><?= $n ?> image<?= $n === 1 ? '' : 's' ?>
<?php foreach ($labels as $label): ?>
  <a class="label" href="../../?labels=<?= rawurlencode($label) ?>"><?= $h($label) ?></a>
<?php endforeach; ?>
</p>
</header>

<?php if ($n === 0): ?>
  <p class="empty">No JPEG files found.</p>
<?php else: ?>
<main class="grid">
<?php foreach ($files as $rel => $mtime): $q = rawurlencode((string) $rel) . '&amp;v=' . $mtime; ?>
  <a href="?img=<?= $q ?>" data-name="<?= $h((string) $rel) ?>" title="<?= $h((string) $rel) ?>">
    <img src="?thumb=<?= $q ?>" alt="<?= $h((string) $rel) ?>" loading="lazy" decoding="async"
         width="<?= THUMB_SIZE ?>" height="<?= THUMB_SIZE ?>">
  </a>
<?php endforeach; ?>
</main>
<?php endif; ?>

<div id="lb" role="dialog" aria-modal="true" aria-label="Image viewer">
  <button id="lb-close" aria-label="Close">&times;</button>
  <button id="lb-prev" aria-label="Previous">&lsaquo;</button>
  <img alt="">
  <button id="lb-next" aria-label="Next">&rsaquo;</button>
  <div id="lb-cap"></div>
</div>

<script>
(() => {
  const links = Array.from(document.querySelectorAll('.grid a'));
  const lb  = document.getElementById('lb');
  const img = lb.querySelector('img');
  const cap = document.getElementById('lb-cap');
  let cur = -1;

  function show(i) {
    const n = links.length;
    cur = ((i % n) + n) % n;                        // wrap around at both ends
    img.src = links[cur].href;
    cap.textContent = `${links[cur].dataset.name}  (${cur + 1} / ${n})`;
    lb.classList.add('open');
    document.body.style.overflow = 'hidden';
    new Image().src = links[(cur + 1) % n].href;    // preload the next image
  }

  function hide() {
    lb.classList.remove('open');
    img.removeAttribute('src');                     // abort a pending large download
    document.body.style.overflow = '';
    cur = -1;
  }

  links.forEach((a, i) => a.addEventListener('click', e => {
    if (e.ctrlKey || e.metaKey || e.shiftKey) return; // keep open-in-new-tab working
    e.preventDefault();
    show(i);
  }));
  document.getElementById('lb-prev').addEventListener('click', () => show(cur - 1));
  document.getElementById('lb-next').addEventListener('click', () => show(cur + 1));
  document.getElementById('lb-close').addEventListener('click', hide);
  lb.addEventListener('click', e => { if (e.target === lb) hide(); }); // backdrop click
  document.addEventListener('keydown', e => {
    if (cur < 0) return;
    if (e.key === 'Escape') hide();
    else if (e.key === 'ArrowLeft') show(cur - 1);
    else if (e.key === 'ArrowRight') show(cur + 1);
  });
})();
</script>
</body>
</html>
