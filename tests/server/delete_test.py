import re, json, urllib.request, urllib.parse, http.cookiejar, subprocess
BASE='http://127.0.0.1:8080'
class NR(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
op=urllib.request.build_opener(NR, urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def go(method, path, data=None, headers={}):
    r=urllib.request.Request(BASE+path, data=data, method=method, headers=headers)
    try: x=op.open(r); return x.status, x.headers, x.read().decode()
    except urllib.error.HTTPError as e: return e.code, e.headers, e.read().decode()
sql=lambda q: subprocess.run(['mysql','-uroot','bestai_test','-N','-e',q],capture_output=True,text=True).stdout.strip()
ok=[]
def check(n,c,x=''): ok.append(c); print(('PASS ' if c else 'FAIL ')+n+('' if c else '  '+str(x)[:300]))
token=open(__import__('os').environ.get('TMPDIR', '/tmp') + '/bat-token.txt').read().strip()
A={'Authorization':'Bearer '+token,'Content-Type':'application/json'}
c,h,b=go('POST','/api.php?a=delete_account', b'{"confirm":"no"}', A); check('delete needs confirm', c==400)
c,h,b=go('GET','/delete-account.php'); check('web delete page', 'Sign in with Google to delete' in b)
c,h,b=go('GET','/auth.php?start=delete'); st=urllib.parse.parse_qs(urllib.parse.urlparse(h['Location']).query)['state'][0]
c,h,b=go('GET','/auth.php?code=good-code&state='+st); m=re.search(r'name="confirm_token" value="([^"]+)"', b)
check('delete confirm page shows account', m and 'james@example.com' in b, b[-500:])
c,h,b=go('POST','/delete-account.php', urllib.parse.urlencode({'confirm_token':m.group(1)}).encode(), {'Content-Type':'application/x-www-form-urlencoded'})
check('without the tick box: not deleted', 'Link expired' in b and sql('select count(*) from users')=='1')
c,h,b=go('POST','/api.php?a=signout', b'{}', A); check('sign out', c==200)
c,h,b=go('GET','/api.php?a=me', None, A); check('token dead after sign-out', c==401)
c,h,b=go('GET','/auth.php?start=delete'); st=urllib.parse.parse_qs(urllib.parse.urlparse(h['Location']).query)['state'][0]
c,h,b=go('GET','/auth.php?code=good-code&state='+st); m=re.search(r'name="confirm_token" value="([^"]+)"', b)
c,h,b=go('POST','/delete-account.php', urllib.parse.urlencode({'confirm_token':m.group(1),'sure':'1'}).encode(), {'Content-Type':'application/x-www-form-urlencoded'})
check('web delete works', 'was deleted' in b and sql('select count(*) from users')=='0' and sql('select count(*) from sessions')=='0', b[-300:])
check('sales records kept without the person', sql('select count(*) from purchases where user_id is null')=='1' and sql('select count(*) from free_gifts')=='1')
print(sum(ok),'passed',len(ok)-sum(ok),'failed')
