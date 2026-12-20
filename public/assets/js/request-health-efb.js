(function () {
  'use strict';
  const seen = new Set();
  let tokenPromise;
  let flushing=false;
  const storageKey='efb_request_health_pending_v1';
  let pending=[];
  try {
    const value=JSON.parse(window.sessionStorage.getItem(storageKey)||'[]');
    if (Array.isArray(value)) pending=value.filter(row=>row && typeof row.operation==='string' && Number.isInteger(row.status) && Number.isFinite(row.time) && Date.now()-row.time<86400000).slice(-8);
  } catch(e) {}
  function persist() { try { window.sessionStorage.setItem(storageKey,JSON.stringify(pending)); } catch(e) {} }
  const send = (data) => fetch(efb_request_health.url, {
    method: 'POST', credentials: 'same-origin', cache: 'no-store',
    body: new URLSearchParams(Object.assign({ action: 'efb_request_health' }, data)),
    signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout ? AbortSignal.timeout(8000) : undefined
  }).then(r => r.ok ? r.json() : null);
  async function flush() {
    if (flushing || !pending.length) return;
    flushing=true;
    try {
      while (pending.length) {
        const row=pending[0];
        if (!tokenPromise) tokenPromise=send({phase:'token'}).finally(()=>{tokenPromise=null;});
        const token=await tokenPromise;
        if (!token?.success || !token.data?.token) break;
        const result=await send({phase:'report',token:token.data.token,operation:row.operation,status:row.status});
        if (!result?.success) break;
        pending.shift(); persist();
      }
    } catch(e) {} finally { flushing=false; }
  }
  window.EFBRequestHealth = {
    report(operation, status) {
      status = Number(status) || 0;
      if (!['form', 'tracker', 'reply', 'upload', 'refresh', 'prepare', 'shield', 'payment', 'verify', 'admin_reply', 'admin_tracker'].includes(operation) ||
          !Number.isInteger(status) || (status !== 0 && (status < 400 || status > 599))) return;
      const key = operation + ':' + status;
      if (seen.has(key) || seen.size >= 8) return;
      seen.add(key);
      // No form values, tracking codes, URLs, error bodies or credentials in reports.
      if (!pending.some(row=>row.operation===operation && row.status===status)) pending.push({operation,status,time:Date.now()});
      pending=pending.slice(-8); persist(); flush();
    }
  };
  if (window.addEventListener) window.addEventListener('online',flush);
  if (pending.length) flush();
}());

(function () {
  'use strict';
  if (typeof document === 'undefined' || typeof efb_request_health === 'undefined' || !efb_request_health.rest_url) return;
  const contexts = new Map();
  const intents = new Map();
  const tickets = new Map();
  // Refusals a retry or an older request would not change. Every other prepare failure
  // (offline, timeout, 429, 5xx, a WAF or REST allow-list blocking the route, a proxy
  // that rewrites Origin) falls back to the request 4.3.0 sent: the page nonce and sid,
  // no runtime_token or request_id. The server still checks that request in full and
  // Form_Runtime::begin() accepts it as an older client.
  // F11: the form gate (role, schedule, total cap, per-person limit) is final as well.
  const FINAL = ['efb_login_required', 'efb_context_expired', 'efb_identity_changed', 'efb_form_missing', 'efb_form_invalid',
    'efb_role_denied', 'efb_form_pending', 'efb_form_closed', 'efb_form_full', 'efb_limit_reached'];
  const GATED = ['efb_login_required', 'efb_role_denied', 'efb_form_pending', 'efb_form_closed', 'efb_form_full', 'efb_limit_reached'];
  const TICKET_FINAL = ['efb_ticket_denied', 'efb_ticket_invalid', 'efb_context_expired', 'efb_identity_changed'];
  const REUSE_MAX = 3600000; // A context prepared on this page within the hour is still signed and live.
  // QA r14 V1: the most of a prepare's round trip the wait is shortened by. Beyond it the 3 s goal is out of reach
  // anyway, and a long trip is more likely a request that queued in the browser (the send may not queue).
  const ROUND_TRIP_MAX = 600;
  // QA r15 V1: the page's clock for Resource Timing (NaN without it: the arrival rule is used then).
  function perfNow() { try { return performance.now(); } catch (e) { return NaN; } }
  // QA r15 V1: this prepare's own Resource Timing entry: undefined while it is not there yet, null when it cannot be
  // told apart from another prepare of the same address that started at the same moment (the arrival rule then).
  function timingOf(url, sent, arrived) {
    if (!isFinite(sent) || typeof performance==='undefined' || !performance.getEntriesByName) return null;
    const list=performance.getEntriesByName(new URL(url, window.location.href).href)
      .filter(e=>e.startTime>=sent-1 && e.responseEnd>0 && e.responseEnd<=arrived+1).sort((a,b)=>a.startTime-b.startTime);
    if (!list.length) return undefined;
    return list.length>1 && list[1].startTime-list[0].startTime<2 ? null : list[0];
  }
  function connectMs(e) { return e.domainLookupStart>0 && e.connectEnd>=e.domainLookupStart ? e.connectEnd-e.domainLookupStart : 0; }
  // QA r15 V1: a real person is never held as "possible spam" because of this page's timing (decisions 22 + 23).
  // When did the server work out wait_ms, on this page's clock (performance.now)? The server took the request in no
  // sooner than it left the browser (requestStart: time queued in the browser, e.g. behind slow images, and the new
  // connection do not count, since the send will not wait for them), and its answer had begun by responseStart: so
  // never later than that (the clamp; a late body does not matter). A round trip longer than the page's fastest one
  // (a busy server, a slow way out) is all taken as spent before the server took the request in: the safe side.
  // Time that every request of this page waits before it leaves (a proxy holding each one) is taken off, as the
  // send waits the same. No same-origin asset with its timing (all from the cache): from responseStart.
  function issuedAt(e, el, arrived) {
    const rs=e.requestStart, fb=e.responseStart;
    if (!(rs>0) || !(fb>=rs) || fb>arrived+1) return null; // another origin without timing: the arrival
    if (el===null) return fb;
    let origin=''; try { origin=new URL(e.name).origin; } catch (x) { return fb; }
    let trip=Infinity, stall=Infinity;
    performance.getEntriesByType('resource').forEach(r=>{
      if (r===e || !(r.transferSize>0) || !(r.requestStart>0) || !(r.responseStart>=r.requestStart) || !['script','link','css','img'].includes(r.initiatorType)) return;
      try { if (new URL(r.name).origin!==origin) return; } catch (x) { return; }
      trip=Math.min(trip, r.responseStart-r.requestStart);
      stall=Math.min(stall, Math.max(0, r.requestStart-r.startTime-connectMs(r)));
    });
    if (trip===Infinity) return fb;
    const own=Math.max(0, rs-e.startTime-connectMs(e));
    const at=rs-Math.min(own, stall)+el+Math.max(0, fb-rs-el-trip);
    return Math.min(fb, Math.max(fb-ROUND_TRIP_MAX, at));
  }
  function timeout(ms) {
    if (typeof AbortSignal !== 'undefined' && AbortSignal.timeout) return AbortSignal.timeout(ms);
    if (typeof AbortController === 'undefined' || typeof setTimeout === 'undefined') return undefined;
    const controller = new AbortController(); setTimeout(() => controller.abort(), ms); return controller.signal;
  }
  function uuid() {
    if (!window.crypto || !window.crypto.getRandomValues) throw new Error('Secure browser randomness unavailable.');
    const bytes = window.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
    const h = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
    return h.slice(0,8)+'-'+h.slice(8,12)+'-'+h.slice(12,16)+'-'+h.slice(16,20)+'-'+h.slice(20);
  }
  function share(fid, value) {
    try { if (typeof efb_var !== 'undefined') { efb_var.nonce=value.nonce; if (!fid) efb_var.sid=value.sid; } } catch (e) {}
    try { if (typeof _efb_core_nonce_ !== 'undefined') _efb_core_nonce_=value.nonce; } catch (e) {}
    try { if (typeof valj_efb_new !== 'undefined') { const f=valj_efb_new.find(f=>Number(f.id)===fid); if (f) f.sid=value.sid; } } catch (e) {}
    try { if (window.EFBHumanShield) window.EFBHumanShield.wpRestNonce=value.nonce; } catch (e) {}
    // F08 §12.1: the signed-in user's login reaches the page here (no-store), never in a cached page.
    try { if (typeof value.user_name === 'string' && value.user_name !== '') { if (typeof ajax_object_efm !== 'undefined') ajax_object_efm.user_name=value.user_name; if (typeof efb_var !== 'undefined' && efb_var) efb_var.user_name=value.user_name; } } catch (e) {}
  }
  function legacy(fid, context) {
    if (context.value && Date.now()-context.issued < REUSE_MAX) return context.value;
    let nonce='', sid='';
    try { if (typeof efb_var !== 'undefined' && efb_var.nonce) nonce=String(efb_var.nonce); } catch (e) {}
    try { if (!nonce && typeof _efb_core_nonce_ !== 'undefined' && _efb_core_nonce_) nonce=String(_efb_core_nonce_); } catch (e) {}
    try { if (fid && typeof valj_efb_new !== 'undefined') { const f=valj_efb_new.find(f=>Number(f.id)===fid); if (f && f.sid) sid=String(f.sid); } } catch (e) {}
    try { if (!sid && typeof efb_var !== 'undefined' && efb_var.sid) sid=String(efb_var.sid); } catch (e) {}
    return {nonce, sid, legacy:true};
  }
  async function prepare(fid, force) {
    fid=Number(fid)||0;
    // -1 marks the confirmation-code page's own widgets (its reCAPTCHA): that
    // page runs as form 0. The server only takes ids >= 0, so -1 was a 400
    // and a "request failure" report on every reCAPTCHA tick.
    if (fid<0) fid=0;
    let context=contexts.get(fid);
    if (!context) { context={}; contexts.set(fid,context); }
    if (context.promise) return context.promise;
    if (!force && context.value && Date.now()-context.time < 240000) return context.value;
    // After a failure, focus and submit use the fallback at once instead of waiting on the route again.
    if (!force && context.retry && Date.now() < context.retry) return legacy(fid,context);
    context.promise=(async () => {
      let response, value;
      const url=efb_request_health.rest_url+'forms/session/prepare', sent=perfNow();
      try {
        response=await fetch(url, {
          method:'POST', credentials:'same-origin', cache:'no-store',
          headers:{'Content-Type':'application/json'},
          // F14: page_sid = the session the page was drawn with, so the server counts one view per page, not two.
          body:JSON.stringify({form_id:fid,runtime_token:context.value ? context.value.runtime_token : '',page_sid:context.value ? '' : legacy(fid,{}).sid}),
          signal:timeout(12000)
        });
        value=await response.json();
      } catch (error) {}
      if (response && response.ok && value && value.nonce && value.sid && value.runtime_token) {
        context.value=value; context.time=context.issued=Date.now(); context.retry=0;
        // QA r14 V1 / r15 V1: when the server issued the wait, on this page's clock (see issuedAt), so the trip there
        // is not counted twice. Without the request's timing: the answer's arrival, as before (always safe).
        const el=typeof value.elapsed_ms==='number' && isFinite(value.elapsed_ms) && value.elapsed_ms>=0 ? value.elapsed_ms : null;
        context.from=context.issued;
        try {
          const arrived=perfNow();
          let e=timingOf(url,sent,arrived);
          if (e===undefined) { await new Promise(r=>setTimeout(r,0)); e=timingOf(url,sent,arrived); }
          const at=e ? issuedAt(e,el,arrived) : null;
          if (at!==null && isFinite(at)) context.from=Math.min(context.issued, context.issued-(perfNow()-at));
        } catch (error) {}
        share(fid,value); return value;
      }
      const status=response ? response.status : 0;
      window.EFBRequestHealth.report('prepare',status>=400 ? status : 0);
      const code=value && typeof value.code==='string' ? value.code : '';
      if (FINAL.includes(code)) {
        // QA r14 V2: a form the server closed for this visitor (full, closed, not open yet, role, limit) is not asked
        // for again on focus or view: each ask was one more 403 in the console. Send still asks (and shows why).
        if (GATED.includes(code)) context.closed=code;
        const error=new Error(value.message || 'The form could not be prepared. Your input has been kept.');
        error.status=status; error.code=code;
        if (value.data && value.data.reopen_at) error.reopen_at=Number(value.data.reopen_at)||0;
        throw error;
      }
      context.retry=Date.now()+(status===429 ? 60000 : 15000);
      return legacy(fid,context);
    })().finally(()=>{context.promise=null;});
    return context.promise;
  }
  window.EFBRuntime={
    prepare,
    rememberTicket(value) { if (value.response_access_token) tickets.set(Number(value.id),{proof:value.response_access_token,time:0}); },
    async prepareTicket(id,force) {
      const ticket=tickets.get(Number(id));
      if (!ticket) return null; // Older server-rendered viewer must reopen through the existing lookup.
      if (ticket.promise) return ticket.promise;
      if (!force && ticket.value && Date.now()-ticket.time<240000) return ticket.value;
      ticket.promise=(async()=>{
        const runtime=await prepare(0);
        let response, value;
        try {
          response=await fetch(efb_request_health.rest_url+'forms/response/session',{
            method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-WP-Nonce':runtime.nonce},
            body:JSON.stringify({id:Number(id),response_access_token:ticket.proof}),
            signal:timeout(12000)
          });
          value=await response.json();
        } catch (error) {}
        if (response && response.ok && value && value.response_upload_token) { ticket.value=value; ticket.time=Date.now(); return value; }
        window.EFBRequestHealth.report('upload',response && response.status>=400 ? response.status : 0);
        if (value && TICKET_FINAL.includes(value.code)) throw new Error(value.message || 'The conversation could not be verified. Your draft has been kept.');
        return null; // Keep the upload token the tracker lookup issued; the server still checks it.
      })().finally(()=>{ticket.promise=null;});
      return ticket.promise;
    },
    async resolve(data,fid,kind) {
      if (!data.runtime_token || !data.request_id) return null;
      try {
        const response=await fetch(efb_request_health.rest_url+'forms/operation/status',{
          method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json'},
          body:JSON.stringify({kind,form_id:fid,request_id:data.request_id,runtime_token:data.runtime_token}),
          signal:timeout(8000)
        });
        const value=await response.json();
        return response.ok && value.state==='done' ? {success:true,data:value.result} : null;
      } catch(error) { return null; }
    },
    // QA r6 G3-6: a send waits until the form's minimum time has passed (the server counts whole seconds: +1 s),
    // so a person who fills the form fast is never taken for a bot. The page shows its usual "sending" state.
    // QA r11: wait_ms (the server's own milliseconds left) instead, plus a small margin: not a whole second more.
    // A server without it keeps the whole-second rule; wait_ms never makes the wait longer than that rule.
    // QA r13 V1: the server counts in milliseconds now, so the margin is 50 ms (it covers the clocks' rounding only).
    // QA r14 V1: no margin. Every rounding is already on the safe side (wait_ms, elapsed_ms rounded up; the session's
    // start rounded down), and the server reads its clock for a send only once WordPress has started for it (some
    // tens of ms after the send arrives): that is the margin.
    waitMs(fid) {
      const c=contexts.get(Number(fid)||0), v=c && c.value ? c.value : null, w=v ? Number(v.wait)||0 : 0;
      const whole=w>0 ? (w+1)*1000 : 0, ms=v && typeof v.wait_ms==='number' && isFinite(v.wait_ms) && v.wait_ms>=0 ? v.wait_ms : null;
      const need=ms===null ? whole : Math.min(whole, ms>0 ? ms : 0);
      // QA r14 V1: counted from when the server issued it (see prepare), not from when its answer arrived.
      return need>0 ? Math.max(0,need-(Date.now()-(c.from||c.issued))) : 0;
    },
    async decorate(data,fid,kind) {
      const value=await prepare(fid);
      const wait=this.waitMs(fid);
      if (wait) await new Promise(r=>setTimeout(r,wait));
      if (!value.runtime_token) {
        // Legacy request: without runtime fields the server handles it exactly as 4.3.0 did.
        delete data.runtime_token; delete data.request_id;
        if (!data.sid && value.sid) data.sid=value.sid;
        return typeof data.nonce==='string' && data.nonce ? Object.assign({},value,{nonce:data.nonce}) : value;
      }
      data.sid=value.sid; data.runtime_token=value.runtime_token;
      const canonical=Object.assign({},data);
      ['sid','runtime_token','request_id','valid','nonce','draft_token','verifications','email_confirms'].forEach(k=>delete canonical[k]);
      const fingerprint=JSON.stringify(canonical), key=kind+':'+fid;
      let intent=intents.get(key);
      if (!intent || intent.fingerprint!==fingerprint) { intent={fingerprint,id:uuid()}; intents.set(key,intent); }
      data.request_id=intent.id;
      return value;
    },
    complete(fid,kind) { intents.delete(kind+':'+fid); },
    // After the server refused this form's context (expired, login changed): forget it, so the
    // next send prepares a new one instead of offering the refused token again for 4 minutes.
    reset(fid) { contexts.delete(Number(fid)||0); },
    invalidate() { contexts.forEach(context=>{context.time=0;}); tickets.forEach(ticket=>{ticket.time=0;}); }
  };
  // QA r14 V2: read once, before the payment script takes ?efb_pay=… out of the address. QA r15 V3: null when this is
  // not a payer's return; else the ids of the form(s) the payment belongs to (empty when not known: every form).
  const PAY_RETURN=paymentReturn();
  function payReturnFor(fid) { return !!PAY_RETURN && (!PAY_RETURN.size || PAY_RETURN.has(fid)); }
  document.addEventListener('focusin',event=>{
    // F16: focus the page itself moves (a step, the error summary, the thank-you heading: tabindex -1) is not the
    // visitor starting the form; on a full form it would only ask for a context the server refuses.
    if (event.target && event.target.getAttribute && event.target.getAttribute('tabindex')==='-1') return;
    // F11/F22: the inputs of a lock or gate card (password, access list) are not the form: it has no context yet.
    if (event.target && event.target.closest && event.target.closest('.efb-gate-card')) return;
    const target=event.target && event.target.closest && event.target.closest('#body_efb,[id^="body_efb_"],[data-formid]');
    if (!target) return;
    const fid=Number(target.dataset.formid || String(target.id||'').replace('body_efb_',''))||0;
    // QA r14 V2: nothing to prepare for on a payer's return page (it shows the payment's result; when that payment
    // took the last place the server refuses the form: a 403 in the console), on a form that shows its confirmation
    // or its full/closed card, or one the server already closed for this visitor. Send still prepares when needed.
    if (payReturnFor(fid) || gated(fid) || (target.querySelector && target.querySelector('#doneTitleEfb'))) return;
    const known=contexts.get(fid);
    if (known && known.closed) return;
    prepare(fid).catch(()=>{});
  },true);
  // QA r12 S3 (owner): the anti-spam minimum runs from when the form is shown on screen, not from the first focus, so
  // a visitor whose browser filled the form and who presses Send at once does not wait the whole minimum after the
  // click. Only a form in view is prepared (a form further down the page when it is scrolled to); the server's check
  // is unchanged (a send before the session's start + minimum is still "too fast").
  function formIdOf(el) { return Number(el.dataset.formid || String(el.id||'').replace('body_efb_',''))||0; }
  function gated(fid) {
    const card=document.querySelector('.efb-gate-card[data-formid="'+fid+'"]');
    return !!(card && card.offsetParent!==null);
  }
  // QA r13 V2: a payer back from the provider (?efb_pay=…, PersiaPay ?Authority=…) sees the result of the payment,
  // not a form to fill: nothing is prepared on view there. When that payment took the last place the server refuses
  // the form (403 efb_form_full), which the browser printed as an error in the console. QA r14 V2: focus neither.
  // QA r15 V3: only for the form the payment belongs to: another form on the same page is prepared as usual (its
  // instant send does not wait the whole minimum after Send). The page noted that form when the payment started
  // (efb_pay_<form id> = the payment's id; PersiaPay: "id"); in another tab or browser it is not known: every form.
  function paymentReturn() {
    let q;
    try { q=new URLSearchParams(window.location.search); } catch (e) { return null; }
    const uid=q.get('efb_pay'), persia=q.has('Authority');
    if (!uid && !persia) return null;
    const fids=new Set();
    try {
      const store=window.sessionStorage;
      if (uid) for (let i=0; i<store.length; i++) { const k=store.key(i), m=/^efb_pay_(\d+)$/.exec(k||''); if (m && store.getItem(k)===uid) fids.add(Number(m[1])); }
      if (persia && Number(store.getItem('id'))>0) fids.add(Number(store.getItem('id')));
    } catch (e) { fids.clear(); }
    // Both kinds of return with only one of them known: not known.
    return uid && persia && fids.size<2 ? new Set() : fids;
  }
  if (typeof IntersectionObserver!=='undefined' && !(PAY_RETURN && !PAY_RETURN.size)) {
    const watched=new WeakSet();
    const io=new IntersectionObserver(entries=>{
      entries.forEach(entry=>{
        if (!entry.isIntersecting) return;
        const fid=formIdOf(entry.target);
        // A lock or gate card is shown instead of the form: it has no context yet (focus prepares it later).
        if (!fid || gated(fid) || payReturnFor(fid)) return;
        io.unobserve(entry.target);
        prepare(fid).catch(()=>{});
      });
    });
    // QA r13 V1: a form already on screen when this runs is prepared at once (the observer answers a frame or more
    // later), so the minimum starts as close as possible to when the visitor saw the form.
    const inView=el=>{ if (el.offsetParent===null) return false; const r=el.getBoundingClientRect(); return r.bottom>0 && r.top<(window.innerHeight||0) && r.width>0; };
    const watch=()=>{
      document.querySelectorAll('[id^="body_efb_"]').forEach(el=>{
        if (watched.has(el)) return;
        watched.add(el);
        const fid=formIdOf(el);
        if (payReturnFor(fid)) return;
        if (fid && !gated(fid) && inView(el)) { prepare(fid).catch(()=>{}); return; }
        io.observe(el);
      });
    };
    watch();
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',watch);
    window.addEventListener('load',watch);
    // A form opened later (a popup) or drawn by a page builder after load.
    document.addEventListener('efb:popup-open',()=>setTimeout(watch,0));
  }
  document.addEventListener('visibilitychange',()=>{if (!document.hidden) window.EFBRuntime.invalidate();});
}());
