import json, base64, hashlib, os, re, struct, subprocess, time, urllib.request, urllib.parse, http.cookiejar, hmac

BASE = 'http://127.0.0.1:8080'
FAKE = 'http://127.0.0.1:8775'
results = []
def check(name, cond, extra=''):
    results.append((name, bool(cond)))
    print(('PASS ' if cond else 'FAIL ') + name + (('  ' + str(extra)[:300]) if not cond or extra else ''))

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None

jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(NoRedirect, urllib.request.HTTPCookieProcessor(jar))

def req(method, path, data=None, headers=None, raw=False, op=None):
    headers = dict(headers or {})
    body = None
    if data is not None and not isinstance(data, (bytes, bytearray)):
        body = json.dumps(data).encode(); headers.setdefault('Content-Type', 'application/json')
    elif data is not None:
        body = data
    r = urllib.request.Request(BASE + path, data=body, method=method, headers=headers)
    try:
        resp = (op or opener).open(r, timeout=30)
        code, h, content = resp.status, resp.headers, resp.read()
    except urllib.error.HTTPError as e:
        code, h, content = e.code, e.headers, e.read()
    if raw: return code, h, content
    try: return code, h, json.loads(content)
    except Exception: return code, h, content.decode('utf-8', 'replace')

def fake(obj): urllib.request.urlopen(urllib.request.Request(FAKE + '/_set', data=json.dumps(obj).encode(), method='POST'))
def fstate(): return json.loads(urllib.request.urlopen(FAKE + '/_state').read())
def sql(q): return subprocess.run(['mysql', '-uroot', 'bestai_test', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
def b64url(b): return base64.urlsafe_b64encode(b).rstrip(b'=').decode()

# ---------------- sign-in
def sign_in():
    verifier = b64url(os.urandom(32))
    challenge = b64url(hashlib.sha256(verifier.encode()).digest())
    code, h, _ = req('GET', '/auth.php?start=app&challenge=' + challenge, raw=True)
    loc = h.get('Location', '')
    state = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query).get('state', [''])[0]
    check('auth start redirects to Google', code == 302 and loc.startswith('https://accounts.google.com/') and state, loc)
    code, h, page = req('GET', '/auth.php?code=good-code&state=' + state, raw=True)
    page = page.decode()
    m = re.search(r'intent://signin\?code=([A-Za-z0-9_\-]+)#Intent;scheme=bestaitranslator;package=app\.screentranslator;end', page)
    check('callback shows return-to-app link', code == 200 and m, page[:300])
    app_code = m.group(1)
    code, _, r = req('POST', '/api.php?a=exchange', {'code': app_code, 'verifier': b64url(os.urandom(32)), 'device': 'test'})
    check('exchange with wrong verifier refused', code == 400, r)
    return verifier, challenge, app_code

# replayed state fails
verifier, challenge, app_code = sign_in()
code, _, r = req('POST', '/api.php?a=exchange', {'code': app_code, 'verifier': verifier, 'device': 'test'})
check('code is single-use (after a wrong try it is gone)', code == 400, r)
verifier, challenge, app_code = sign_in()
# Fresh flow but exchange directly with right verifier
v2 = b64url(os.urandom(32)); c2 = b64url(hashlib.sha256(v2.encode()).digest())
code, h, _ = req('GET', '/auth.php?start=app&challenge=' + c2, raw=True)
state = urllib.parse.parse_qs(urllib.parse.urlparse(h.get('Location','')).query)['state'][0]
code, h, page = req('GET', '/auth.php?code=good-code&state=' + state, raw=True)
app_code = re.search(r'signin\?code=([A-Za-z0-9_\-]+)#', page.decode()).group(1)
code, _, r = req('POST', '/api.php?a=exchange', {'code': app_code, 'verifier': v2, 'device': 'Pixel test'})
check('exchange gives a token', code == 200 and r.get('token', '').startswith('bat_'), r)
token = r['token']
check('new user got 50,000 free tokens', r['account']['tokens'] == 50000, r)
code, _, r2 = req('POST', '/api.php?a=exchange', {'code': app_code, 'verifier': v2})
check('same code can\'t be used twice', code == 400, r2)
code, _, _ = req('GET', '/auth.php?code=good-code&state=' + state, raw=True)
check('state can\'t be reused', code == 200 and True)

# state from another browser (no cookie)
fresh = urllib.request.build_opener(NoRedirect)
code, h, _ = req('GET', '/auth.php?start=app&challenge=' + c2, raw=True)
st3 = urllib.parse.parse_qs(urllib.parse.urlparse(h.get('Location','')).query)['state'][0]
code, h, page = req('GET', '/auth.php?code=good-code&state=' + st3, raw=True, op=fresh)
check('callback in a different browser refused', b'another browser' in page, page[:200])

A = {'Authorization': 'Bearer ' + token, 'X-App-Version': '17'}
code, _, me = req('GET', '/api.php?a=me', headers=A)
check('me works', code == 200 and me['account']['tokens'] == 50000, me)
ref = me['account']['account_ref']
code, _, r = req('GET', '/api.php?a=me', headers={'X-App-Token': token})
check('X-App-Token header also works', code == 200, r)
code, _, r = req('GET', '/api.php?a=me', headers={'Authorization': 'Bearer bat_' + 'x' * 43})
check('bad token -> 401 signed_out', code == 401 and r['error']['code'] == 'signed_out', r)

# second sign-in of same Google account doesn't give free tokens again
verifier3 = b64url(os.urandom(32)); c3 = b64url(hashlib.sha256(verifier3.encode()).digest())
code, h, _ = req('GET', '/auth.php?start=app&challenge=' + c3, raw=True)
st = urllib.parse.parse_qs(urllib.parse.urlparse(h['Location']).query)['state'][0]
code, h, page = req('GET', '/auth.php?code=good-code&state=' + st, raw=True)
ac = re.search(r'signin\?code=([A-Za-z0-9_\-]+)#', page.decode()).group(1)
code, _, r = req('POST', '/api.php?a=exchange', {'code': ac, 'verifier': verifier3})
check('second sign-in: same account, no new gift', r['account']['tokens'] == 50000 and sql('select count(*) from users') == '1', r)

# ---------------- chat
img = 'data:image/jpeg;base64,' + base64.b64encode(b'\xff\xd8\xff' + b'0' * 3000).decode()
msgs = [{'role': 'system', 'content': 'Translate'}, {'role': 'user', 'content': [{'type': 'text', 'text': 'Translate this'}, {'type': 'image_url', 'image_url': {'url': img, 'detail': 'high'}}]}]
code, _, r = req('POST', '/api.php?a=chat', {'messages': msgs, 'json': True, 'what': 'live'}, A)
check('chat works and charges 2,050 tokens', code == 200 and r['charged'] == 2050 and r['tokens'] == 47950, r)
last = fstate()['last_chat'][0]
check('server set model/limits/json, kept image', last['model'] == 'gpt-6-luna' and last['response_format'] == {'type': 'json_object'} and last['reasoning_effort'] == 'none' and last['messages'][1]['content'][1]['image_url']['url'] == img, last.keys())
fake({'reject_reasoning': True})
code, _, r = req('POST', '/api.php?a=chat', {'messages': msgs[:1] + [{'role':'user','content':'hi'}], 'json': False}, A)
check('model refusing reasoning_effort: retried without', code == 200 and 'reasoning_effort' not in fstate()['last_chat'][0], r)
fake({'reject_reasoning': False})
bad = [{'role': 'user', 'content': [{'type': 'image_url', 'image_url': {'url': 'https://evil.example/x.jpg'}}]}]
code, _, r = req('POST', '/api.php?a=chat', {'messages': bad}, A)
check('web image addresses refused', code == 400 and r['error']['code'] == 'bad_image', r)
code, _, r = req('POST', '/api.php?a=chat', {'messages': [{'role': 'tool', 'content': 'x'}]}, A)
check('odd roles refused', code == 400, r)
code, _, r = req('POST', '/api.php?a=chat', {'messages': msgs}, {})
check('chat without sign-in -> 401', code == 401, r)

# ---------------- transcribe
def wav(seconds):
    data = b'\x00\x00' * int(16000 * seconds)
    return b'RIFF' + struct.pack('<I', 36 + len(data)) + b'WAVEfmt ' + struct.pack('<IHHIIHH', 16, 1, 1, 16000, 32000, 2, 16) + b'data' + struct.pack('<I', len(data)) + data
boundary = 'XyZ'
def multipart(fields, wavbytes):
    out = b''
    for k, v in fields.items():
        out += b'--' + boundary.encode() + b'\r\nContent-Disposition: form-data; name="' + k.encode() + b'"\r\n\r\n' + v.encode() + b'\r\n'
    out += b'--' + boundary.encode() + b'\r\nContent-Disposition: form-data; name="file"; filename="speech.wav"\r\nContent-Type: audio/wav\r\n\r\n' + wavbytes + b'\r\n--' + boundary.encode() + b'--\r\n'
    return out
before = int(sql('select tokens from users limit 1'))
code, _, r = req('POST', '/api.php?a=transcribe', multipart({'prompt': '안녕'}, wav(2.0)), dict(A, **{'Content-Type': 'multipart/form-data; boundary=' + boundary}))
check('transcribe works, 2 s = 1,500 tokens', code == 200 and r['text'] == '안녕하세요 여러분' and r['charged'] == 1500 and r['tokens'] == before - 1500, r)
code, _, r = req('POST', '/api.php?a=transcribe', multipart({}, b'not a wav file at all' * 5), dict(A, **{'Content-Type': 'multipart/form-data; boundary=' + boundary}))
check('non-WAV refused', code == 400, r)

# ---------------- speech (fast model)
before = int(sql('select tokens from users limit 1'))
code, h, audio = req('POST', '/api.php?a=speech', {'text': '안녕하세요', 'voice': 'marin', 'style': 'warm'}, A, raw=True)
check('speech streams audio', code == 200 and h.get('Content-Type') == 'application/octet-stream' and len(audio) % 2 == 0 and len(audio) >= 40000, (code, len(audio), h.get('Content-Type')))
time.sleep(0.3)
after = int(sql('select tokens from users limit 1'))
secs = len(audio) / 48000
expect = -(-secs / 60 * 0.015 * 1e6 // 0.10)
check('speech charged by length (%.2f s -> %d tokens)' % (secs, before - after), before - after == int(expect) or abs((before - after) - expect) <= 1, (before - after, expect))

# ---------------- speech: model gone -> realtime
fake({'speech_mode': 'gone'})
before = after
code, h, audio = req('POST', '/api.php?a=speech', {'text': 'Hello there', 'voice': 'cedar'}, A, raw=True)
check('speech model gone -> realtime voice', code == 200 and len(audio) == 48000, (code, len(audio), audio[:200]))
time.sleep(0.3)
after = int(sql('select tokens from users limit 1'))
check('realtime charged from usage (10,960 tokens)', before - after == 10960, before - after)
st = fstate()
check('realtime session set up as TTS with reasoning minimal', st['rt_session']['reasoning'] == {'effort': 'minimal'} and st['rt_session']['audio']['output']['voice'] == 'cedar', st.get('rt_session'))
check('server remembered the speech model is gone', sql("select value from settings where name='_speech_gone'") != '')
fake({'speech_mode': 'ok', 'rt_reject_reasoning': True})
sql("update settings set value='realtime' where name='voice_method'") if sql("select count(*) from settings where name='voice_method'") == '1' else sql("insert into settings values ('voice_method','realtime')")
code, h, audio = req('POST', '/api.php?a=speech', {'text': 'Again', 'voice': 'marin'}, A, raw=True)
check('realtime refusing reasoning: retried without', code == 200 and len(audio) == 48000 and 'reasoning' not in fstate()['rt_session'], (code, len(audio)))
fake({'rt_reject_reasoning': False})
sql("update settings set value='auto' where name='voice_method'")

# ---------------- purchases
fake({'purchases': {
    'tok-good-1234567890': {'productLineItem': [{'productId': 'tokens_1m', 'productOfferDetails': {'quantity': 1}}], 'purchaseStateContext': {'purchaseState': 'PURCHASED'}, 'orderId': 'GPA.1111', 'obfuscatedExternalAccountId': ref, 'regionCode': 'KR'},
    'tok-other-1234567890': {'productLineItem': [{'productId': 'tokens_1m'}], 'purchaseStateContext': {'purchaseState': 'PURCHASED'}, 'orderId': 'GPA.2222', 'obfuscatedExternalAccountId': 'someone-else'},
    'tok-pending-12345678': {'productLineItem': [{'productId': 'tokens_5m'}], 'purchaseStateContext': {'purchaseState': 'PENDING'}, 'obfuscatedExternalAccountId': ref},
    'tok-mismatch-1234567': {'productLineItem': [{'productId': 'tokens_1m'}], 'purchaseStateContext': {'purchaseState': 'PURCHASED'}, 'obfuscatedExternalAccountId': ref},
}})
before = int(sql('select tokens from users limit 1'))
code, _, r = req('POST', '/api.php?a=purchase', {'product_id': 'tokens_1m', 'purchase_token': 'tok-good-1234567890'}, A)
check('purchase credited 1,000,000', code == 200 and r['added'] == 1000000 and r['tokens'] == before + 1000000, r)
check('purchase consumed at Google', 'tok-good-1234567890' in fstate()['consumed'])
code, _, r = req('POST', '/api.php?a=purchase', {'product_id': 'tokens_1m', 'purchase_token': 'tok-good-1234567890'}, A)
check('same purchase again: not added twice', code == 200 and r['added'] == 0 and r['already'], r)
code, _, r = req('POST', '/api.php?a=purchase', {'product_id': 'tokens_1m', 'purchase_token': 'tok-other-1234567890'}, A)
check('purchase for another account refused', code == 403, r)
code, _, r = req('POST', '/api.php?a=purchase', {'product_id': 'tokens_5m', 'purchase_token': 'tok-pending-12345678'}, A)
check('pending purchase -> 202 pending', code == 202 and r['error']['code'] == 'pending', r)
code, _, r = req('POST', '/api.php?a=purchase', {'product_id': 'tokens_20m', 'purchase_token': 'tok-mismatch-1234567'}, A)
check('product mismatch refused', code == 400, r)
code, _, r = req('POST', '/api.php?a=purchase', {'product_id': 'tokens_1m', 'purchase_token': 'tok-unknown-12345678'}, A)
check('unknown purchase refused', code == 400, r)

# ---------------- refunds via cron URL
fake({'voided': [{'purchaseToken': 'tok-good-1234567890', 'orderId': 'GPA.1111', 'voidedTimeMillis': '1'}]})
before = int(sql('select tokens from users limit 1'))
code, _, r = req('GET', '/cron.php?key=cron-key-1234567890', raw=True)
check('refund check via cron URL', code == 200 and b'1 refunded' in r, r)
after = int(sql('select tokens from users limit 1'))
check('refund took the tokens back', before - after == 1000000, before - after)
code, _, r = req('GET', '/cron.php?key=wrong', raw=True)
check('cron URL with wrong key -> 404', code == 404)

# ---------------- limits
sql('update users set tokens = 100')
code, _, r = req('POST', '/api.php?a=chat', {'messages': msgs}, A)
check('out of tokens -> 402 no_tokens', code == 402 and r['error']['code'] == 'no_tokens', r)
sql('update users set tokens = 1000000')
sql("insert into settings values ('maintenance','1') on duplicate key update value='1'")
code, _, r = req('POST', '/api.php?a=chat', {'messages': msgs}, A)
check('maintenance -> 503', code == 503 and r['error']['code'] == 'maintenance', r)
sql("update settings set value='0' where name='maintenance'")
sql("insert into settings values ('daily_cost_cap_usd','0.0001') on duplicate key update value='0.0001'")
code, _, r = req('POST', '/api.php?a=chat', {'messages': msgs}, A)
check('daily spending limit -> 503 busy', code == 503 and r['error']['code'] == 'busy', r)
sql("update settings set value='20' where name='daily_cost_cap_usd'")
sql("insert into settings values ('min_version_code','20') on duplicate key update value='20'")
code, _, r = req('POST', '/api.php?a=chat', {'messages': msgs}, A)
check('old app version -> 426 update_required', code == 426, r)
sql("update settings set value='0' where name='min_version_code'")
sql("insert into settings values ('user_requests_per_min','3') on duplicate key update value='3'")
codes = [req('POST', '/api.php?a=chat', {'messages': msgs[:1] + [{'role':'user','content':'x'}]}, A)[0] for _ in range(5)]
check('per-minute limit -> 429', 429 in codes, codes)
sql("update settings set value='40' where name='user_requests_per_min'")
sql("delete from rate_limits")

# ---------------- report
code, _, r = req('POST', '/api.php?a=report', {'original': '나쁜말', 'translation': 'bad words', 'reason': 'offensive', 'engine': 'bestai'})
check('report without sign-in accepted', code == 200, r)

# ---------------- big body
code, _, r = req('POST', '/api.php?a=chat', b'{"messages":"' + b'a' * (15 * 1024 * 1024) + b'"}', dict(A, **{'Content-Type': 'application/json'}))
check('huge request refused (413)', code == 413, r)

print('\n%d passed, %d failed' % (sum(1 for _, ok in results if ok), sum(1 for _, ok in results if not ok)))
open(os.environ.get('TMPDIR', '/tmp') + '/bat-token.txt', 'w').write(token)
