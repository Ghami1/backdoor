<?php
session_start();

/*
  LIGHT FILE EDITOR V5
  - 1 file saja
  - Login sederhana
  - Browse folder
  - Edit file teks
  - Upload file
  - Upload ZIP + extract aman
  - Tombol delete aman: move to _lfe_trash
  - Anti double action saat refresh: POST Redirect GET
  - Backup otomatis saat save
  PENTING:
  1. Rename file ini menjadi index.php
  2. Taruh di folder rahasia, contoh: /sys-login-84kq/index.php
  3. Ganti password di bawah
  4. Hapus panel ini kalau sudah selesai recovery
*/

$USERNAME = "admin";
$PASSWORD = "ganti_password_ini";

// =====================
// SET BASE FOLDER
// =====================
// Jika panel berada DI LUAR public_html:
// contoh: /home/user/domains/domain.com/sys-login-84kq/index.php
// gunakan: realpath(__DIR__ . "/../public_html")
//
// Jika panel berada DI DALAM public_html:
// contoh: /home/user/domains/domain.com/public_html/sys-login-84kq/index.php
// gunakan: realpath(__DIR__ . "/..")
$BASE_DIR = realpath(__DIR__ . "/../public_html");

// Kalau folder di atas tidak ada, fallback ke folder atas panel
if (!$BASE_DIR || !is_dir($BASE_DIR)) {
    $BASE_DIR = realpath(__DIR__ . "/..");
}

// File teks yang boleh diedit
$EDITABLE_EXTS = [
    "php", "html", "htm", "css", "js", "txt", "xml", "json", "blade.php", "env", "htaccess"
];

// Upload aman untuk restore dari Wayback/static assets.
// Default: PHP TIDAK BOLEH diupload supaya tidak jadi celah shell.
// Kalau benar-benar perlu upload PHP, tambahkan "php" ke list ini secara manual.
$UPLOAD_EXTS = [
    "html", "htm", "css", "js", "txt", "xml", "json",
    "jpg", "jpeg", "png", "gif", "webp", "svg", "ico",
    "pdf", "webmanifest", "map",
    "woff", "woff2", "ttf", "eot",
    "zip"
];

// Maksimal upload 50MB
$MAX_UPLOAD_BYTES = 50 * 1024 * 1024;

// Folder/file yang disembunyikan dari panel
$HIDE_NAMES = [
    basename(__FILE__),
];

// =====================
// HELPER
// =====================
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, "UTF-8");
}

function flash_redirect($dirRel, $fileRel = "", $msg = "", $err = "") {
    if ($msg !== "") $_SESSION["lfe_msg"] = $msg;
    if ($err !== "") $_SESSION["lfe_err"] = $err;

    $url = "?dir=" . urlencode(normalize_rel($dirRel));
    if ($fileRel !== "") {
        $url .= "&file=" . urlencode(normalize_rel($fileRel));
    }
    header("Location: " . $url);
    exit;
}

function normalize_rel($rel) {
    $rel = str_replace("\\", "/", (string)$rel);
    $rel = trim($rel, "/");
    $parts = [];
    foreach (explode("/", $rel) as $p) {
        if ($p === "" || $p === ".") continue;
        if ($p === "..") {
            array_pop($parts);
            continue;
        }
        $parts[] = $p;
    }
    return implode("/", $parts);
}

function safe_path($base, $rel) {
    $rel = normalize_rel($rel);
    $path = $rel === "" ? $base : $base . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $rel);

    if (file_exists($path)) {
        $real = realpath($path);
        if (!$real) return false;
        if (strpos($real, $base) !== 0) return false;
        return $real;
    }

    $parent = realpath(dirname($path));
    if (!$parent || strpos($parent, $base) !== 0) return false;
    return $path;
}

function rel_from_abs($base, $abs) {
    $rel = str_replace("\\", "/", substr($abs, strlen($base)));
    return trim($rel, "/");
}

function get_ext_safe($name) {
    $lower = strtolower(basename($name));
    if ($lower === ".htaccess") return "htaccess";
    if ($lower === ".env") return "env";
    if (substr($lower, -10) === ".blade.php") return "blade.php";
    return strtolower(pathinfo($lower, PATHINFO_EXTENSION));
}

function is_editable_file($file, $exts) {
    if (!is_file($file)) return false;
    $ext = get_ext_safe($file);
    return in_array($ext, $exts, true);
}

function is_upload_allowed($name, $exts) {
    $base = basename($name);

    // Blok nama mencurigakan
    if ($base === "" || strpos($base, "\0") !== false) return false;

    // Blok hidden/system file kecuali .htaccess/.env kalau masuk whitelist
    if ($base[0] === "." && !in_array(get_ext_safe($base), $exts, true)) return false;

    $ext = get_ext_safe($base);
    return in_array($ext, $exts, true);
}

function format_size($bytes) {
    $bytes = (int)$bytes;
    if ($bytes < 1024) return $bytes . " B";
    if ($bytes < 1048576) return round($bytes / 1024, 1) . " KB";
    return round($bytes / 1048576, 1) . " MB";
}

function mkdir_p($dir) {
    if (is_dir($dir)) return true;
    return @mkdir($dir, 0755, true);
}

function zip_entry_is_safe($name) {
    $name = str_replace("\\", "/", $name);
    if ($name === "" || strpos($name, "\0") !== false) return false;
    if (strpos($name, "../") !== false || strpos($name, "..\\") !== false) return false;
    if (substr($name, 0, 1) === "/" || preg_match('/^[a-zA-Z]:\//', $name)) return false;
    return true;
}

// =====================
// LOGIN
// =====================
if (isset($_GET["logout"])) {
    session_destroy();
    header("Location: ?");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["login"])) {
    if (hash_equals($USERNAME, $_POST["username"] ?? "") && hash_equals($PASSWORD, $_POST["password"] ?? "")) {
        $_SESSION["lfe_login"] = true;
        header("Location: ?");
        exit;
    }
    $login_error = "Username atau password salah.";
}

if (empty($_SESSION["lfe_login"])) {
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Light File Editor Login</title>
<style>
body{margin:0;background:#0b1020;color:#e5eeff;font-family:Arial,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.box{width:100%;max-width:380px;background:#111a2f;border:1px solid #263653;border-radius:16px;padding:24px;box-shadow:0 18px 50px rgba(0,0,0,.35)}
h1{margin:0 0 18px;font-size:24px}
input,button{width:100%;box-sizing:border-box;border-radius:10px;padding:13px;font-size:15px}
input{background:#070b18;color:#fff;border:1px solid #31415f;margin-bottom:12px}
button{background:#2f5bff;color:#fff;border:0;font-weight:800;cursor:pointer}
.err{background:#fee2e2;color:#991b1b;padding:10px;border-radius:8px;margin-bottom:12px}
small{display:block;color:#9fb2d4;text-align:center;margin-top:12px}
</style>
</head>
<body>
<div class="box">
<h1>⚡ Light File Editor V5</h1>
<?php if (!empty($login_error)): ?><div class="err"><?=h($login_error)?></div><?php endif; ?>
<form method="post">
<input name="username" placeholder="Username" required>
<input name="password" type="password" placeholder="Password" required>
<button name="login" value="1">Login</button>
</form>
<small>Gunakan hanya untuk domain milik sendiri.</small>
</div>
</body>
</html>
<?php
exit;
}

// =====================
// ACTION
// =====================
$msg = $_SESSION["lfe_msg"] ?? "";
$err = $_SESSION["lfe_err"] ?? "";
unset($_SESSION["lfe_msg"], $_SESSION["lfe_err"]);

$dirRel = normalize_rel($_GET["dir"] ?? "");
$currentDir = safe_path($BASE_DIR, $dirRel);
if (!$currentDir || !is_dir($currentDir)) {
    $dirRel = "";
    $currentDir = $BASE_DIR;
}

$fileRel = normalize_rel($_GET["file"] ?? "");
$filePath = $fileRel !== "" ? safe_path($BASE_DIR, $fileRel) : false;

if (isset($_GET["download"]) && $filePath && is_file($filePath)) {
    header("Content-Type: application/octet-stream");
    header("Content-Disposition: attachment; filename=\"" . basename($filePath) . "\"");
    header("Content-Length: " . filesize($filePath));
    readfile($filePath);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_file"])) {
    $saveRel = normalize_rel($_POST["file"] ?? "");
    $savePath = safe_path($BASE_DIR, $saveRel);

    if (!$savePath || !is_file($savePath)) {
        flash_redirect($dirRel, "", "", "File tidak ditemukan.");
    } elseif (!is_editable_file($savePath, $EDITABLE_EXTS)) {
        flash_redirect($dirRel, $saveRel, "", "Extension file ini tidak diizinkan untuk diedit.");
    } elseif (!is_writable($savePath)) {
        flash_redirect($dirRel, $saveRel, "", "File tidak writable. Ubah permission file ke 644 dulu: " . $saveRel);
    } else {
        $backup = $savePath . ".bak-" . date("Ymd-His");
        @copy($savePath, $backup);
        $ok = @file_put_contents($savePath, $_POST["content"] ?? "");
        if ($ok === false) {
            flash_redirect($dirRel, $saveRel, "", "Gagal simpan file. Cek permission folder/file.");
        } else {
            $newDirRel = normalize_rel(dirname($saveRel) === "." ? "" : dirname($saveRel));
            flash_redirect($newDirRel, $saveRel, "File berhasil disimpan. Backup dibuat: " . basename($backup), "");
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["create_file"])) {
    $name = trim($_POST["new_file"] ?? "");
    $name = str_replace(["\\", "/"], "", $name);
    if ($name === "") {
        $err = "Nama file kosong.";
    } else {
        $targetRel = normalize_rel($dirRel . "/" . $name);
        $targetPath = safe_path($BASE_DIR, $targetRel);
        $okExt = is_upload_allowed($name, $EDITABLE_EXTS);
        if (!$targetPath) {
            $err = "Path tidak valid.";
        } elseif (file_exists($targetPath)) {
            $err = "File sudah ada.";
        } elseif (!$okExt) {
            $err = "Extension file tidak diizinkan.";
        } elseif (!is_writable($currentDir)) {
            $err = "Folder tidak writable. Ubah permission folder ke 755/775.";
        } else {
            file_put_contents($targetPath, "");
            @chmod($targetPath, 0644);
            flash_redirect($dirRel, $targetRel, "File dibuat: " . $name, "");
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["upload_file"])) {
    if (empty($_FILES["upload"]["name"])) {
        $err = "Pilih file dulu.";
    } elseif ($_FILES["upload"]["error"] !== UPLOAD_ERR_OK) {
        $err = "Upload gagal. Error code: " . $_FILES["upload"]["error"];
    } elseif ($_FILES["upload"]["size"] > $MAX_UPLOAD_BYTES) {
        $err = "File terlalu besar. Maksimal " . format_size($MAX_UPLOAD_BYTES);
    } elseif (!is_writable($currentDir)) {
        $err = "Folder tujuan tidak writable. Ubah permission folder ke 755/775.";
    } else {
        $name = basename($_FILES["upload"]["name"]);
        $ext = get_ext_safe($name);

        if (!is_upload_allowed($name, $UPLOAD_EXTS)) {
            $err = "Extension upload tidak diizinkan: " . h($ext);
        } else {
            $targetRel = normalize_rel($dirRel . "/" . $name);
            $targetPath = safe_path($BASE_DIR, $targetRel);

            if (!$targetPath) {
                $err = "Path upload tidak valid.";
            } elseif (file_exists($targetPath)) {
                $backup = $targetPath . ".old-" . date("Ymd-His");
                @rename($targetPath, $backup);
            }

            if (!$err) {
                if (@move_uploaded_file($_FILES["upload"]["tmp_name"], $targetPath)) {
                    @chmod($targetPath, 0644);
                    flash_redirect($dirRel, $targetRel, "Upload sukses: " . $name, "");
                } else {
                    flash_redirect($dirRel, "", "", "Gagal memindahkan file upload.");
                }
            }
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["upload_zip"])) {
    if (empty($_FILES["zipfile"]["name"])) {
        $err = "Pilih file ZIP dulu.";
    } elseif ($_FILES["zipfile"]["error"] !== UPLOAD_ERR_OK) {
        $err = "Upload ZIP gagal. Error code: " . $_FILES["zipfile"]["error"];
    } elseif ($_FILES["zipfile"]["size"] > $MAX_UPLOAD_BYTES) {
        $err = "ZIP terlalu besar. Maksimal " . format_size($MAX_UPLOAD_BYTES);
    } elseif (strtolower(pathinfo($_FILES["zipfile"]["name"], PATHINFO_EXTENSION)) !== "zip") {
        $err = "File harus .zip";
    } elseif (!class_exists("ZipArchive")) {
        $err = "ZipArchive tidak aktif di server. Aktifkan PHP zip extension atau upload file satu-satu.";
    } elseif (!is_writable($currentDir)) {
        $err = "Folder tujuan tidak writable. Ubah permission folder ke 755/775.";
    } else {
        $zip = new ZipArchive();
        if ($zip->open($_FILES["zipfile"]["tmp_name"]) !== true) {
            $err = "ZIP tidak bisa dibuka.";
        } else {
            $extracted = 0;
            $skipped = 0;
            $maxFiles = 2000;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                if ($i >= $maxFiles) {
                    $skipped++;
                    continue;
                }

                $entry = $zip->getNameIndex($i);
                $entry = str_replace("\\", "/", $entry);

                if (!zip_entry_is_safe($entry)) {
                    $skipped++;
                    continue;
                }

                // Skip folder
                if (substr($entry, -1) === "/") {
                    $targetDir = safe_path($BASE_DIR, normalize_rel($dirRel . "/" . $entry));
                    if ($targetDir && strpos($targetDir, $BASE_DIR) === 0) {
                        mkdir_p($targetDir);
                    }
                    continue;
                }

                $entryBase = basename($entry);
                if (!is_upload_allowed($entryBase, $UPLOAD_EXTS)) {
                    $skipped++;
                    continue;
                }

                // Jangan extract file zip di dalam zip
                if (strtolower(pathinfo($entryBase, PATHINFO_EXTENSION)) === "zip") {
                    $skipped++;
                    continue;
                }

                $targetRel = normalize_rel($dirRel . "/" . $entry);
                $targetPath = safe_path($BASE_DIR, $targetRel);
                if (!$targetPath) {
                    $skipped++;
                    continue;
                }

                $targetDir = dirname($targetPath);
                if (!mkdir_p($targetDir)) {
                    $skipped++;
                    continue;
                }

                if (file_exists($targetPath)) {
                    @rename($targetPath, $targetPath . ".old-" . date("Ymd-His"));
                }

                $stream = $zip->getStream($entry);
                if (!$stream) {
                    $skipped++;
                    continue;
                }

                $out = @fopen($targetPath, "wb");
                if (!$out) {
                    fclose($stream);
                    $skipped++;
                    continue;
                }

                while (!feof($stream)) {
                    fwrite($out, fread($stream, 8192));
                }

                fclose($stream);
                fclose($out);
                @chmod($targetPath, 0644);
                $extracted++;
            }

            $zip->close();
            flash_redirect($dirRel, "", "ZIP selesai diextract. Berhasil: {$extracted}, dilewati: {$skipped}.", "");
        }
    }
}


if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_item"])) {
    $deleteRel = normalize_rel($_POST["delete_path"] ?? "");
    $deletePath = safe_path($BASE_DIR, $deleteRel);

    if ($deleteRel === "" || !$deletePath || !file_exists($deletePath)) {
        $err = "File/folder tidak ditemukan.";
    } elseif ($deletePath === $BASE_DIR) {
        $err = "Base folder tidak boleh dihapus.";
    } else {
        $trashDir = $BASE_DIR . DIRECTORY_SEPARATOR . "_lfe_trash";
        if (!is_dir($trashDir)) {
            @mkdir($trashDir, 0755, true);
        }

        if (!is_writable(dirname($deletePath)) || !is_writable($trashDir)) {
            $err = "Gagal delete. Folder tidak writable.";
        } else {
            $safeName = preg_replace('/[^a-zA-Z0-9._-]+/', "_", basename($deletePath));
            $trashName = date("Ymd-His") . "_" . $safeName;
            $trashPath = $trashDir . DIRECTORY_SEPARATOR . $trashName;

            if (@rename($deletePath, $trashPath)) {
                flash_redirect($dirRel, "", "Berhasil dipindahkan ke trash: _lfe_trash/" . $trashName, "");
            } else {
                $err = "Gagal delete/move to trash.";
            }
        }
    }
}


// Reload content
$editContent = "";
$editName = "";
$canEdit = false;
if ($filePath && is_file($filePath)) {
    $editName = rel_from_abs($BASE_DIR, $filePath);
    $canEdit = is_editable_file($filePath, $EDITABLE_EXTS);
    if ($canEdit) {
        $editContent = file_get_contents($filePath);
    }
}

// List folder
$items = @scandir($currentDir);
$dirs = [];
$files = [];
if ($items) {
    foreach ($items as $item) {
        if ($item === "." || $item === "..") continue;
        if (in_array($item, $HIDE_NAMES, true)) continue;
        $abs = $currentDir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($abs)) $dirs[] = $item;
        elseif (is_file($abs)) $files[] = $item;
    }
    natcasesort($dirs);
    natcasesort($files);
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Light File Editor</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#0b1020;color:#e5eeff;font-family:Arial,sans-serif}
.top{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:14px 18px;background:#111827;border-bottom:1px solid #2b3a59;position:sticky;top:0;z-index:2}
.brand{font-weight:800;font-size:20px}
.base{color:#9fb2d4;font-size:13px;word-break:break-all}
.logout{color:#ffb4b4;text-decoration:none;font-weight:700}
.wrap{display:grid;grid-template-columns:410px 1fr;min-height:calc(100vh - 58px)}
.side{border-right:1px solid #2b3a59;padding:14px;background:#111827}
.main{padding:18px}
.path{background:#081022;border:1px solid #2b3a59;border-radius:10px;padding:10px;margin-bottom:12px;color:#9fb2d4;word-break:break-all}
.msg{background:#dcfce7;color:#166534;padding:10px;border-radius:10px;margin-bottom:12px}
.err{background:#fee2e2;color:#991b1b;padding:10px;border-radius:10px;margin-bottom:12px}
.warn{background:#fef3c7;color:#92400e;padding:10px;border-radius:10px;margin-bottom:12px}
input,button,textarea{font-family:inherit}
input{width:100%;background:#070b18;color:#fff;border:1px solid #31415f;border-radius:10px;padding:10px}
input[type=file]{padding:8px}
button,.btn{background:#2f5bff;color:white;border:0;border-radius:9px;padding:9px 12px;text-decoration:none;font-weight:700;cursor:pointer;display:inline-block}
.btn.gray{background:#334155}
.btn.green{background:#16a34a}
.btn.orange{background:#d97706}.btn.red{background:#dc2626}
.list{border:1px solid #2b3a59;border-radius:12px;overflow:hidden;background:#0b1326}
.row{display:grid;grid-template-columns:1fr auto;gap:8px;align-items:center;padding:10px 12px;border-bottom:1px solid #21304d}
.row:last-child{border-bottom:0}
.name{word-break:break-all;color:#e5eeff;text-decoration:none}
.meta{color:#9fb2d4;font-size:12px}
.editor{width:100%;height:62vh;background:#050814;color:#e5eeff;border:1px solid #31415f;border-radius:12px;padding:14px;font-family:Consolas,monospace;font-size:14px;line-height:1.5}
.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.card{border:1px dashed #31415f;border-radius:14px;padding:28px;text-align:center;color:#9fb2d4}
.box{border:1px solid #2b3a59;border-radius:12px;padding:12px;margin:12px 0;background:#0b1326}
.box h3{margin:0 0 10px;font-size:16px}
.formline{display:flex;gap:8px;align-items:center;margin-top:8px}
.formline input{min-width:0}
@media(max-width:980px){.wrap{grid-template-columns:1fr}.side{border-right:0;border-bottom:1px solid #2b3a59}.editor{height:55vh}}
</style>
</head>
<body>
<div class="top">
  <div>
    <div class="brand">⚡ Light File Editor V5</div>
    <div class="base">Base: <?=h($BASE_DIR)?></div>
  </div>
  <a class="logout" href="?logout=1">Logout</a>
</div>

<div class="wrap">
  <aside class="side">
    <div class="path">Folder: /<?=h($dirRel)?></div>

    <?php if ($dirRel !== ""):
      $parent = normalize_rel(dirname($dirRel));
      if ($parent === ".") $parent = "";
    ?>
      <p><a class="btn gray" href="?dir=<?=urlencode($parent)?>">⬅ Naik folder</a></p>
    <?php endif; ?>

    <div class="box">
      <h3>Buat file</h3>
      <form class="formline" method="post">
        <input name="new_file" placeholder="buat-file.html">
        <button name="create_file" value="1">Buat</button>
      </form>
    </div>

    <div class="box">
      <h3>Upload file</h3>
      <form method="post" enctype="multipart/form-data">
        <input type="file" name="upload">
        <div class="formline">
          <button class="btn green" name="upload_file" value="1">Upload</button>
        </div>
      </form>
      <p class="meta">PHP upload sengaja diblok default. Untuk restore Wayback, pakai html/css/js/images.</p>
    </div>

    <div class="box">
      <h3>Upload ZIP & Extract</h3>
      <form method="post" enctype="multipart/form-data">
        <input type="file" name="zipfile" accept=".zip">
        <div class="formline">
          <button class="btn orange" name="upload_zip" value="1">Upload ZIP</button>
        </div>
      </form>
      <p class="meta">ZIP diextract ke folder ini. File lama otomatis jadi .old-tanggal.</p>
    </div>

    <p class="meta">Allowed edit: <?=h(implode(", ", $EDITABLE_EXTS))?></p>

    <div class="list">
      <?php foreach ($dirs as $d):
        $r = normalize_rel($dirRel . "/" . $d);
      ?>
        <div class="row">
          <a class="name" href="?dir=<?=urlencode($r)?>">📁 <?=h($d)?></a>
          <span class="meta">
            folder
            <?php if ($d !== "_lfe_trash"): ?>
            <form method="post" style="display:inline" onsubmit="return confirm('Pindahkan folder ini ke trash? <?=h($d)?>');">
              <input type="hidden" name="delete_path" value="<?=h($r)?>">
              <button class="btn red" name="delete_item" value="1" style="padding:5px 8px;margin-left:6px;font-size:12px">Delete</button>
            </form>
            <?php endif; ?>
          </span>
        </div>
      <?php endforeach; ?>

      <?php foreach ($files as $f):
        $abs = $currentDir . DIRECTORY_SEPARATOR . $f;
        $r = normalize_rel($dirRel . "/" . $f);
        $editable = is_editable_file($abs, $EDITABLE_EXTS);
      ?>
        <div class="row">
          <a class="name" href="<?= $editable ? ('?dir='.urlencode($dirRel).'&file='.urlencode($r)) : ('?dir='.urlencode($dirRel)) ?>">
            📄 <?=h($f)?>
          </a>
          <span class="meta">
            <?=h(format_size(filesize($abs)))?>
            <form method="post" style="display:inline" onsubmit="return confirm('Pindahkan file ini ke trash? <?=h($f)?>');">
              <input type="hidden" name="delete_path" value="<?=h($r)?>">
              <button class="btn red" name="delete_item" value="1" style="padding:5px 8px;margin-left:6px;font-size:12px">Delete</button>
            </form>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
  </aside>

  <main class="main">
    <?php if ($msg): ?><div class="msg"><?=h($msg)?></div><?php endif; ?>
    <?php if ($err): ?><div class="err"><?=h($err)?></div><?php endif; ?>

    <div class="warn">
      Setelah recovery selesai, hapus panel ini atau ganti nama folder panel supaya tidak jadi celah.
    </div>

    <?php if ($editName && $canEdit): ?>
      <h2>Edit: <?=h($editName)?></h2>
      <form method="post">
        <input type="hidden" name="file" value="<?=h($editName)?>">
        <textarea class="editor" name="content"><?=h($editContent)?></textarea>
        <div class="actions">
          <button class="btn green" name="save_file" value="1">Simpan Perubahan</button>
          <a class="btn gray" href="?download=1&file=<?=urlencode($editName)?>">Download</a>
          <a class="btn gray" target="_blank" href="/<?=h($editName)?>">Buka</a>
        </div>
      </form>
      <form method="post" onsubmit="return confirm('Pindahkan file ini ke trash? <?=h($editName)?>');" style="margin-top:10px">
        <input type="hidden" name="delete_path" value="<?=h($editName)?>">
        <button class="btn red" name="delete_item" value="1">Delete File</button>
        <span class="meta">Delete akan memindahkan file ke folder _lfe_trash, bukan hapus permanen.</span>
      </form>
      <?php if (!is_writable($filePath)): ?>
        <p class="err">File ini tidak writable. Ubah permission file ke 644 dulu dari hosting.</p>
      <?php endif; ?>
    <?php elseif ($editName && !$canEdit): ?>
      <div class="card">File ini tidak termasuk extension yang boleh diedit.</div>
    <?php else: ?>
      <div class="card">
        <h2>Pilih file di kiri untuk edit.</h2>
        <p>Upload akan masuk ke folder yang sedang dibuka di kiri.</p>
      </div>
    <?php endif; ?>
  </main>
</div>
</body>
</html>
