import test from 'node:test';
import assert from 'node:assert/strict';
import { apiClient } from '../../resources/js/api/apiClient.ts';

test('two-factor login waits for confirmation, sends bearer only privately, clears on expiry', async t => {
  const store = () => {
    const entries = new Map<string,string>();
    return {getItem:(key:string)=>entries.get(key) ?? null, setItem:(k:string,v:string)=>entries.set(k,v), removeItem:(k:string)=>entries.delete(k)};
  };
  const tab=store(), persistent=store();
  Object.defineProperty(globalThis,'sessionStorage',{value:tab,configurable:true});
  Object.defineProperty(globalThis,'localStorage',{value:persistent,configurable:true});
  const calls: Array<[string, string|null]> = [];
  t.mock.method(globalThis,'fetch',async (url:string,options:RequestInit)=>{
    calls.push([url,new Headers(options.headers).get('Authorization')]);
    if(url.endsWith('/login')) return Response.json({requires_2fa:true,temp_token:'pending'});
    if(url.endsWith('/verify-2fa')) return Response.json({token:'issued',user:{id:1}});
    if(url.endsWith('/captcha')) return Response.json({site_key:'public'});
    return Response.json({message:'Expired'},{status:401});
  });
  await apiClient.login({email:'artist@example.org',password:'test',captcha_token:'test'});
  assert.equal(apiClient.getToken(),null);
  await apiClient.verify2FA('pending','123456',false);
  assert.equal(tab.getItem('auth_token'),'issued');
  assert.equal(persistent.getItem('auth_token'),null);
  await apiClient.captcha();
  await assert.rejects(apiClient.me());
  assert.equal(apiClient.getToken(),null);
  assert.deepEqual(calls.slice(-2),[['/api/token/auth/captcha',null],['/api/token/auth/me','Bearer issued']]);
});
