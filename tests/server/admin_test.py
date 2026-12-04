import re, time, hmac, hashlib, struct, base64, urllib.request, urllib.parse, http.cookiejar, subprocess
BASE='http://127.0.0.1:8080'
results=[]
def check(n,c,x=''):
    results.append(c); print(('PASS ' if c else 'FAIL ')+n+('' if c else '  '+str(x)[:400]))
jar=http.cookiejar.CookieJar()
class NR(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
op=urllib.request.build_opener(NR, urllib.request.HTTPCookieProcessor(jar))
def get(path):
    try: r=op.open(BASE+path,timeout=20); return r.status, r.headers, r.read().decode()
    except urllib.error.HTTPError as e: return e.code, e.headers, e.read().decode()
def post(path, data):
    r=urllib.request.Request(BASE+path, data=urllib.parse.urlencode(data).encode(), method='POST')
    try: x=op.open(r,timeout=20); return x.status, x.headers, x.read().decode()
    except urllib.error.HTTPError as e: return e.code, e.headers, e.read().decode()
def csrf(html): m=re.search(r'name="csrf" value="([^"]+)"', html); return m.group(1) if m else ''
def totp(secret, step=None):
    key=base64.b32decode(secret+'='*((8-len(secret)%8)%8))
    step=step if step is not None else int(time.time()//30)
    h=hmac.new(key, struct.pack('>Q', step), hashlib.sha1).digest(); o=h[19]&15
    return '%06d' % ((struct.unpack('>I', h[o:o+4])[0]&0x7fffffff)%1000000)
sql=lambda q: subprocess.run(['mysql','-uroot','bestai_test','-N','-e',q],capture_output=True,text=True).stdout.strip()

c,h,html=get('/admin/'); check('admin says no admin yet', 'setup.php' in html, html[:200])
c,h,html=post('/setup.php', {'setup_key':'wrong-key-123','username':'james','password':'a-very-long-password-1','password2':'a-very-long-password-1'})
check('setup refuses wrong key', "doesn't match" in html.replace('&#039;',"'"), html[-500:])
c,h,html=post('/setup.php', {'setup_key':'my-setup-key-123','username':'james','password':'short','password2':'short'})
check('setup refuses short password', '12 characters' in html)
c,h,html=post('/setup.php', {'setup_key':'my-setup-key-123','username':'james','password':'a-very-long-password-1','password2':'a-very-long-password-1'})
check('setup creates admin', 'Admin account created' in html, html[-400:])
c,h,html=get('/setup.php'); check('setup gone after first admin', c==404)

c,h,html=get('/admin/'); token=csrf(html)
check('login page with CSRF field', token and 'Sign in' in html)
check('security headers', "frame-ancestors 'none'" in h.get('Content-Security-Policy','') and h.get('X-Frame-Options')=='DENY', dict(h))
c,h,html=post('/admin/', {'do':'login','username':'james','password':'a-very-long-password-1'})
check('POST without CSRF refused', c==400, (c, html[:100]))
c,h,html=post('/admin/', {'csrf':token,'do':'login','username':'james','password':'wrong-password-xx'})
check('wrong password refused', 'Wrong username or password' in html, html[-300:])
c,h,html=post('/admin/', {'csrf':token,'do':'login','username':'james','password':'a-very-long-password-1'})
check('right password -> redirect', c==302, c)
c,h,html=get('/admin/'); token=csrf(html)
m=re.search(r'Key: <code>([A-Z2-7 ]+)</code>', html); secret=m.group(1).replace(' ','') if m else ''
check('first sign-in asks to link authenticator', secret and 'setup key' in html, html[-600:])
c,h,html=post('/admin/', {'csrf':token,'do':'setup','code':'000000'})
check('wrong setup code refused', "isn't right" in html.replace('&#039;',"'"))
token=csrf(html)
c,h,html=post('/admin/', {'csrf':token,'do':'setup','code':totp(secret)})
check('right setup code -> signed in', c==302, (c, html[-300:]))
c,h,html=get('/admin/'); token=csrf(html)
check('dashboard shows', 'users in total' in html and 'Needs attention' in html, html[:300])
check('dashboard warns to delete setup.php', 'Delete setup.php' in html)
for p in ['users','user&id=1','packs','settings','purchases','usage','reports','security','tools']:
    c,h,html=get('/admin/?p='+p)
    check('page %s loads' % p, c==200 and '<nav class="top">' in html and 'Fatal' not in html and 'Warning' not in html, html[-300:])
c,h,html=get('/admin/?p=reports'); check('report visible', 'bad words' in html)
c,h,html=get('/admin/?p=user&id=1'); token=csrf(html)
before=int(sql('select tokens from users where id=1'))
c,h,html=post('/admin/', {'csrf':token,'do':'user_adjust','user_id':'1','amount':'25,000','reason':'Thanks for testing'})
check('add tokens', int(sql('select tokens from users where id=1'))==before+25000)
c,h,html=post('/admin/', {'csrf':token,'do':'user_adjust','user_id':'1','amount':'-5000','reason':'Fix'})
check('take tokens', int(sql('select tokens from users where id=1'))==before+20000)
c,h,html=get('/admin/?p=user&id=1'); check('history shows admin change', 'Thanks for testing' in html)
c,h,html=get('/admin/?p=settings'); token=csrf(html)
form={'csrf':token,'do':'settings_save'}
for m2 in re.finditer(r'<input id="([a-z_]+)" name="\1" value="([^"]*)"', html): form[m2.group(1)]=m2.group(2).replace('&amp;','&')
for m2 in re.finditer(r'<textarea id="([a-z_]+)" name="\1"[^>]*>([^<]*)</textarea>', html): form[m2.group(1)]=m2.group(2)
for m2 in re.finditer(r'<input type="checkbox" name="([a-z_]+)" checked>', html): form[m2.group(1)]='on'
form['free_tokens']='60000'; form['announcement']='Welcome! <script>alert(1)</script>'
form.pop('maintenance',None)
c,h,html=post('/admin/', form); c,h,html=get('/admin/?p=settings')
check('settings saved', sql("select value from settings where name='free_tokens'")=='60000', html[:500])
check('announcement escaped in admin', '&lt;script&gt;' in html and '<script>alert' not in html)
form['voice_method']='banana'; form['csrf']=csrf(html)
c,h,html=post('/admin/', form); c,h,html=get('/admin/?p=settings')
check('bad value refused with a message', 'type auto, speech or realtime' in html, html[:800])
c,h,html=get('/admin/?p=packs'); token=csrf(html)
c,h,html=post('/admin/', {'csrf':token,'do':'pack_save','id':'0','product_id':'tokens_100k','title':'100,000 tokens','tokens':'100000','price':'0.99','sort':'0','active':'on'})
check('pack added', sql("select tokens from packs where product_id='tokens_100k'")=='100000')
c,h,html=post('/admin/', {'csrf':token,'do':'pack_save','id':'0','product_id':'Bad Id!','title':'x','tokens':'1','price':'1'})
check('bad product id refused', sql("select count(*) from packs where title='x'")=='0')
c,h,html=get('/admin/?p=packs'); check('packs show earnings', '× your cost' in html)
c,h,html=get('/admin/?p=tools'); token=csrf(html)
c,h,html=post('/admin/', {'csrf':token,'do':'test_openai'}); c,h,html=get('/admin/?p=tools')
check('OpenAI test', 'gpt-6-luna is available' in html, html[:1500])
c,h,html=post('/admin/', {'csrf':csrf(html),'do':'test_play'}); c,h,html=get('/admin/?p=tools')
check('Play test', 'purchases can be checked' in html, re.findall(r'class="flash[^"]*">([^<]*)', html))
# Sign out, sign in again with code
c,h,html=post('/admin/', {'csrf':csrf(html),'do':'logout'})
c,h,html=get('/admin/?p=users'); check('signed out', 'Sign in' in html and 'users in total' not in html)
token=csrf(html)
c,h,html=post('/admin/', {'csrf':token,'do':'login','username':'james','password':'a-very-long-password-1'})
c,h,html=get('/admin/'); token=csrf(html)
check('second sign-in asks for code', '6-digit code' in html)
used=totp(secret)
c,h,html=post('/admin/', {'csrf':token,'do':'code','code':used})
check('code reuse refused (same 30 s step as setup)', c==200 and "isn't right" in html.replace('&#039;',"'"), (c, html[-200:]))
# wait for the next step
time.sleep(31 - time.time() % 30)
c,h,html=post('/admin/', {'csrf':csrf(html),'do':'code','code':totp(secret)})
check('fresh code accepted', c==302, (c, html[-200:]))
# lockout after 5 wrong passwords
op2=urllib.request.build_opener(NR, urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def p2(data):
    r=urllib.request.Request(BASE+'/admin/', data=urllib.parse.urlencode(data).encode(), method='POST')
    try: x=op2.open(r); return x.status, x.read().decode()
    except urllib.error.HTTPError as e: return e.code, e.read().decode()
x=op2.open(BASE+'/admin/').read().decode(); t=csrf(x)
for i in range(5): p2({'csrf':t,'do':'login','username':'james','password':'nope-nope-nope'})
c,html=p2({'csrf':t,'do':'login','username':'james','password':'a-very-long-password-1'})
check('locked after 5 wrong passwords', 'locked' in html, html[-300:])
sql("update admins set locked_until=NULL, failed_logins=0")
print('\n%d passed, %d failed' % (sum(results), len(results)-sum(results)))
