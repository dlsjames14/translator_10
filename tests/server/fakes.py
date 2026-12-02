# Fake OpenAI + Google endpoints for testing the PHP server locally.
import json, base64, threading, asyncio, sys, time
from http.server import ThreadingHTTPServer, BaseHTTPRequestHandler
from urllib.parse import urlparse, parse_qs

STATE = {"purchases": {}, "consumed": [], "voided": [], "chat_bodies": [], "reject_reasoning": False, "speech_mode": "ok"}

def jwt(payload):
    b = lambda d: base64.urlsafe_b64encode(json.dumps(d).encode()).rstrip(b'=').decode()
    return b({"alg":"RS256"}) + "." + b(payload) + ".sig"

class H(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"
    def log_message(self, *a): pass
    def body(self):
        n = int(self.headers.get('Content-Length') or 0)
        return self.rfile.read(n) if n else b''
    def send_json(self, code, obj):
        data = json.dumps(obj).encode()
        self.send_response(code); self.send_header('Content-Type','application/json'); self.send_header('Content-Length',str(len(data))); self.end_headers(); self.wfile.write(data)
    def do_GET(self):
        u = urlparse(self.path)
        if u.path.startswith('/v1/models/'):
            return self.send_json(200, {"id": u.path.split('/')[-1]})
        if '/purchases/productsv2/tokens/' in u.path:
            tok = u.path.split('/')[-1]
            if self.headers.get('Authorization') != 'Bearer fake-play-token':
                return self.send_json(401, {"error":{"message":"bad auth"}})
            p = STATE["purchases"].get(tok)
            if not p: return self.send_json(404, {"error":{"message":"not found"}})
            return self.send_json(200, p)
        if u.path.endswith('/purchases/voidedpurchases'):
            return self.send_json(200, {"voidedPurchases": STATE["voided"]})
        if u.path == '/_state':
            return self.send_json(200, {k: v for k, v in STATE.items() if k != 'chat_bodies'} | {"last_chat": STATE["chat_bodies"][-1:] })
        self.send_json(404, {})
    def do_POST(self):
        u = urlparse(self.path); raw = self.body()
        if u.path == '/_set':
            STATE.update(json.loads(raw)); return self.send_json(200, {"ok": True})
        if u.path == '/v1/chat/completions':
            if self.headers.get('Authorization') != 'Bearer sk-test-key':
                return self.send_json(401, {"error":{"message":"bad key","code":"invalid_api_key"}})
            b = json.loads(raw); STATE["chat_bodies"].append(b)
            if STATE["reject_reasoning"] and 'reasoning_effort' in b:
                return self.send_json(400, {"error":{"message":"Unsupported parameter: reasoning_effort","param":"reasoning_effort"}})
            return self.send_json(200, {"choices":[{"message":{"content":"{\"lines\":[{\"original\":\"안녕\",\"translation\":\"Hi\",\"complete\":true}]}"}}],
                                        "usage":{"prompt_tokens":1500,"prompt_tokens_details":{"cached_tokens":500},"completion_tokens":200}})
        if u.path == '/v1/audio/transcriptions':
            ok = b'name="model"' in raw and b'gpt-transcribe' in raw and b'RIFF' in raw
            return self.send_json(200 if ok else 400, {"text": "안녕하세요 여러분"} if ok else {"error":{"message":"bad"}})
        if u.path == '/v1/audio/speech':
            mode = STATE["speech_mode"]
            if mode == 'gone':
                return self.send_json(404, {"error":{"message":"The model gpt-4o-mini-tts does not exist","code":"model_not_found"}})
            self.send_response(200); self.send_header('Content-Type','application/octet-stream'); self.send_header('Transfer-Encoding','chunked'); self.end_headers()
            for i in range(10):   # 1 second of audio in 0.1 s pieces, one odd-sized
                chunk = b'\x01\x02' * 2400 + (b'\x07' if i == 3 else b'') if i != 4 else b'\x09'
                self.wfile.write(b'%x\r\n' % len(chunk) + chunk + b'\r\n'); self.wfile.flush(); time.sleep(0.02)
            self.wfile.write(b'0\r\n\r\n'); return
        if u.path == '/token':   # Google OAuth code exchange
            q = parse_qs(raw.decode())
            if q.get('code') != ['good-code'] or q.get('client_secret') != ['test-secret']:
                return self.send_json(400, {"error":"invalid_grant"})
            return self.send_json(200, {"id_token": jwt({"iss":"https://accounts.google.com","aud":"test-client.apps.googleusercontent.com","sub":"1234567890","email":"james@example.com","email_verified":True,"name":"James","exp":int(time.time())+3600})})
        if u.path == '/sa-token':
            q = parse_qs(raw.decode())
            ok = q.get('grant_type') == ['urn:ietf:params:oauth:grant-type:jwt-bearer'] and len(q.get('assertion',[''])[0].split('.')) == 3
            return self.send_json(200 if ok else 400, {"access_token":"fake-play-token","expires_in":3600} if ok else {"error":"bad"})
        if u.path.endswith(':consume'):
            STATE["consumed"].append(u.path.split('/tokens/')[1].split(':')[0]); return self.send_json(200, {})
        self.send_json(404, {})

async def ws_main():
    import websockets
    async def handler(ws, *args):
        auth = None
        try:
            auth = ws.request.headers.get('Authorization')
        except Exception:
            auth = ws.request_headers.get('Authorization')
        reasoning_seen = None
        async for msg in ws:
            ev = json.loads(msg)
            if ev['type'] == 'session.update':
                reasoning_seen = 'reasoning' in ev['session']
                STATE['rt_session'] = ev['session']
                if STATE.get('rt_reject_reasoning') and reasoning_seen:
                    await ws.send(json.dumps({"type":"error","error":{"type":"invalid_request_error","param":"session.reasoning","message":"Unknown parameter: reasoning"}}))
                    continue
                await ws.send(json.dumps({"type":"session.updated"}))
            elif ev['type'] == 'response.create':
                if STATE.get('rt_reject_reasoning') and reasoning_seen:
                    continue
                await ws.send(json.dumps({"type":"response.created","response":{"id":"resp_1"}}))
                for i in range(5):
                    await ws.send(json.dumps({"type":"response.output_audio.delta","response_id":"resp_1","delta":base64.b64encode(b'\x00\x01'*4800).decode()}))
                await ws.send(json.dumps({"type":"response.done","response":{"id":"resp_1","status":"completed","usage":{"input_tokens":120,"output_tokens":60,"output_token_details":{"text_tokens":10,"audio_tokens":50}}}}))
    if hasattr(websockets, 'asyncio'):
        from websockets.asyncio.server import serve
    else:
        serve = websockets.serve
    async with serve(handler, '127.0.0.1', 8776):
        await asyncio.Future()

threading.Thread(target=lambda: asyncio.run(ws_main()), daemon=True).start()
ThreadingHTTPServer(('127.0.0.1', 8775), H).serve_forever()
