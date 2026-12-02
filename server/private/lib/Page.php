<?php
declare(strict_types=1);

/** The HTML frame shared by the web pages (sign-in, account deletion, privacy, admin panel). */
final class Page
{
    public static string $nonce = '';

    public static function start(string $title, bool $wide = false): void
    {
        self::$nonce = Util::randomToken(16);
        Util::securityHeaders(self::$nonce);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow">'
            . '<title>' . Util::h($title) . '</title><style nonce="' . self::$nonce . '">' . self::css() . '</style>'
            . '</head><body><main class="' . ($wide ? 'wide' : 'narrow') . '">';
    }

    public static function end(): void
    {
        echo '</main></body></html>';
    }

    public static function script(string $js): string
    {
        return '<script nonce="' . self::$nonce . '">' . $js . '</script>';
    }

    private static function css(): string
    {
        return <<<'CSS'
:root{--bg:#f5f6fb;--card:#fff;--text:#1d2030;--muted:#5d6377;--line:#e2e5ef;--accent:#3949ab;--ok:#2e7d32;--bad:#c62828;--warn:#b45309}
@media (prefers-color-scheme:dark){:root{--bg:#12131a;--card:#1c1e28;--text:#eceef6;--muted:#a3a8bb;--line:#2f3242;--accent:#8c9eff;--ok:#81c784;--bad:#ef9a9a;--warn:#ffb74d}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
main{margin:0 auto;padding:20px 16px 48px}main.narrow{max-width:560px}main.wide{max-width:1180px}
h1{font-size:24px;margin:8px 0 4px}h2{font-size:18px;margin:26px 0 8px}h3{font-size:15px;margin:16px 0 6px}
a{color:var(--accent)}p{margin:8px 0}.muted{color:var(--muted)}.small{font-size:13px}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:16px;margin:12px 0}
.ok{color:var(--ok)}.bad{color:var(--bad)}.warn{color:var(--warn)}
.btn,button{display:inline-block;border:0;border-radius:10px;padding:11px 18px;font:inherit;font-weight:600;cursor:pointer;background:var(--accent);color:#fff;text-decoration:none}
.btn.big{font-size:17px;padding:14px 22px;width:100%;text-align:center}
.btn.light,button.light{background:transparent;color:var(--accent);border:1px solid var(--line)}
button.danger{background:var(--bad);color:#fff}
input,select,textarea{font:inherit;color:inherit;background:var(--bg);border:1px solid var(--line);border-radius:8px;padding:9px 10px;width:100%}
input[type=checkbox]{width:auto;margin-right:6px}textarea{min-height:80px}label{display:block;font-weight:600;margin:12px 0 4px}
.help{font-size:13px;color:var(--muted);margin-top:3px}
.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.row>*{flex:0 0 auto}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px}
.stat{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:12px}
.stat b{display:block;font-size:22px}.stat span{font-size:13px;color:var(--muted)}
table{width:100%;border-collapse:collapse;background:var(--card);border:1px solid var(--line);border-radius:12px;overflow:hidden;font-size:14px}
th,td{text-align:left;padding:8px 10px;border-bottom:1px solid var(--line);vertical-align:top}th{font-size:12px;text-transform:uppercase;color:var(--muted);letter-spacing:.03em}
.scroll{overflow-x:auto}
nav.top{display:flex;gap:4px;flex-wrap:wrap;margin:0 0 10px;padding:8px;background:var(--card);border:1px solid var(--line);border-radius:12px}
nav.top a{padding:6px 10px;border-radius:8px;text-decoration:none;color:var(--text);font-size:14px}nav.top a.on{background:var(--accent);color:#fff}
.flash{padding:10px 14px;border-radius:10px;margin:10px 0;border:1px solid var(--line);background:var(--card)}
.flash.good{border-color:var(--ok)}.flash.badf{border-color:var(--bad)}
code{background:var(--bg);padding:1px 5px;border-radius:5px;word-break:break-all}
.bar{height:8px;background:var(--accent);border-radius:4px;min-width:2px}
CSS;
    }
}
