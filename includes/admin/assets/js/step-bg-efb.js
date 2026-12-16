/* ==========================================================================
   F19 - per-step background (solid colour or linear/radial gradient)
   --------------------------------------------------------------------------
   Two parts:
   1. The core (sanitize, resolve, CSS, contrast): the JavaScript twin of
      includes/step-bg-functions-efb.php - change one, change the other. The
      vectors in tests/fixtures/step-bg-vectors.json hold both to the same
      output byte for byte. It has no DOM dependency and loads in Node.
   2. The builder: the "Step background" section of the step settings panel,
      the paint of the step header on the canvas and the stylesheet of the
      in-admin preview. wp-admin only; the front end gets its CSS from PHP and
      needs no JavaScript at all (a step's fieldset carries its background, so
      showing a step shows its background).

   Data keys: docs/feature-gaps/F19-step-backgrounds.fa.md §5. Values are
   structured scalars, never CSS strings.
   ========================================================================== */
(function (root) {
   'use strict';

   var KEYS = ['step_bg_type', 'step_bg_color', 'step_bg_stops', 'step_bg_angle', 'step_bg_pos', 'step_bg_opacity', 'step_bg_text', 'mobile_step_bg',
      // F19 phase 2: a picture (step_bg_type "image"), as efb_step_bg_keys_efb().
      'step_bg_image', 'step_bg_image_m', 'step_bg_size', 'step_bg_focal', 'step_bg_overlay', 'step_bg_overlay_op', 'step_bg_fixed'];
   var URL_RE = /^https?:\/\/[a-z0-9.-]+(?::\d{1,5})?\/[A-Za-z0-9\-._~\/%!$&*+,;=:@]*\.(?:jpe?g|png|gif|webp|avif)(?:\?[A-Za-z0-9\-._~\/%!$&*+,;=:@]*)?$/i;
   var TEXT_SEL = '.col-form-label,.col-form-label>span:not(.text-danger),label.hStyleOpEfb,small.form-text[id$="-des"]';

   /* ---- core ---------------------------------------------------------- */

   function hex(v) {
      if (typeof v !== 'string') return '';
      var m = /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.exec(v.trim());
      if (!m) return '';
      var h = m[1].toLowerCase();
      if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
      return '#' + h;
   }

   function int(v, min, max) {
      var n;
      if (typeof v === 'number') {
         if (!isFinite(v)) return '';
         n = v;
      } else if (typeof v === 'string' && /^-?\d{1,6}(\.\d{1,6})?$/.test(v.trim())) {
         n = parseFloat(v.trim());
      } else {
         return '';
      }
      n = Math.floor(n + 0.5);
      if (n < min) n = min;
      if (n > max) n = max;
      return String(n);
   }

   function parseStops(v) {
      if (typeof v !== 'string' || v.length > 200) return [];
      var out = [];
      var parts = v.split(',');
      for (var i = 0; i < parts.length && out.length < 5; i++) {
         var m = /^(#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6})\s+(\d{1,3})$/.exec(parts[i].trim());
         if (!m) continue;
         var pos = parseInt(m[2], 10);
         if (pos > 100) pos = 100;
         out.push([hex(m[1]), pos]);
      }
      if (out.length < 2) return [];
      return out.map(function (s, i) { return [s, i]; })
         .sort(function (a, b) { return a[0][1] === b[0][1] ? a[1] - b[1] : a[0][1] - b[0][1]; })
         .map(function (x) { return x[0]; });
   }

   function stopsString(stops) {
      return stops.map(function (s) { return s[0] + ' ' + s[1]; }).join(',');
   }

   /* A picture URL that is safe inside url("…"), as efb_step_bg_url_efb(). */
   function url(v) {
      if (typeof v !== 'string') return '';
      v = v.trim();
      if (v === '' || v.length > 2048) return '';
      return URL_RE.test(v) ? v : '';
   }

   function focal(v) {
      var m = typeof v === 'string' ? /^\s*(\d{1,3}(?:\.\d+)?)\s+(\d{1,3}(?:\.\d+)?)\s*$/.exec(v) : null;
      return m ? int(m[1], 0, 100) + ' ' + int(m[2], 0, 100) : '';
   }

   function sanitizeKey(k, v) {
      switch (k) {
         case 'step_bg_type': return typeof v === 'string' && ['none', 'solid', 'linear', 'radial', 'image'].indexOf(v) !== -1 ? v : '';
         case 'step_bg_image': case 'step_bg_image_m': return url(v);
         case 'step_bg_size': return typeof v === 'string' && ['cover', 'contain'].indexOf(v) !== -1 ? v : '';
         case 'step_bg_focal': return focal(v);
         case 'step_bg_overlay': return hex(v);
         case 'step_bg_overlay_op': return int(v, 0, 100);
         case 'step_bg_fixed': return v === '1' || v === 1 || v === true ? '1' : '';
         case 'step_bg_color': return hex(v);
         case 'step_bg_stops': return stopsString(parseStops(v));
         case 'step_bg_angle': return int(v, 0, 360);
         case 'step_bg_opacity': return int(v, 0, 100);
         case 'step_bg_pos': return typeof v === 'string' && ['center', 'top', 'bottom', 'left', 'right'].indexOf(v) !== -1 ? v : '';
         case 'step_bg_text': return v === 'auto' ? 'auto' : hex(v);
         case 'mobile_step_bg': return typeof v === 'string' && ['none', 'solid'].indexOf(v) !== -1 ? v : '';
      }
      return '';
   }

   function get(row, k) {
      return row && typeof row === 'object' && Object.prototype.hasOwnProperty.call(row, k) ? row[k] : null;
   }

   function resolve(row, form0, opts) {
      opts = opts || {};
      var own = sanitizeKey('step_bg_type', get(row, 'step_bg_type'));
      var src = null;
      if (own !== '') {
         src = row;
      } else {
         var def = sanitizeKey('step_bg_type', get(form0, 'step_bg_type'));
         if (def !== '' && def !== 'none') src = form0;
      }
      if (src === null) return null;
      var type = sanitizeKey('step_bg_type', get(src, 'step_bg_type'));
      if (type === 'none') return null;
      var op = sanitizeKey('step_bg_opacity', get(src, 'step_bg_opacity'));
      op = op === '' ? 100 : parseInt(op, 10);
      var stops, kind, img = null;
      if (type === 'image') {
         var u = url(get(src, 'step_bg_image'));
         if (u === '') return null;
         var ov = hex(get(src, 'step_bg_overlay'));
         var ovop = sanitizeKey('step_bg_overlay_op', get(src, 'step_bg_overlay_op'));
         op = ovop === '' ? 40 : parseInt(ovop, 10);
         stops = [[ov === '' ? '#000000' : ov, 0]];
         var imageOk = Object.prototype.hasOwnProperty.call(opts, 'image') ? !!opts.image : !!opts.gradient;
         kind = imageOk ? 'image' : 'solid';
         if (imageOk) {
            var size = sanitizeKey('step_bg_size', get(src, 'step_bg_size'));
            var fc = focal(get(src, 'step_bg_focal'));
            img = {
               url: u,
               url_m: url(get(src, 'step_bg_image_m')),
               size: size === '' ? 'cover' : size,
               focal: fc === '' ? '50% 50%' : fc.replace(' ', '% ') + '%',
               fixed: sanitizeKey('step_bg_fixed', get(src, 'step_bg_fixed')) === '1'
            };
         }
      } else if (type === 'solid') {
         var c = hex(get(src, 'step_bg_color'));
         if (c === '') return null;
         stops = [[c, 0]];
         kind = 'solid';
      } else {
         stops = parseStops(get(src, 'step_bg_stops'));
         if (!stops.length) return null;
         kind = opts.gradient ? type : 'solid';
         if (kind === 'solid') stops = [[stops[0][0], 0]];
      }
      var angle = sanitizeKey('step_bg_angle', get(src, 'step_bg_angle'));
      var pos = sanitizeKey('step_bg_pos', get(src, 'step_bg_pos'));
      var mob = opts.mobile ? sanitizeKey('mobile_step_bg', get(src, 'mobile_step_bg')) : '';
      if (mob === 'solid' && kind === 'solid') mob = '';
      return {
         image: img,
         kind: kind,
         stops: stops,
         angle: angle === '' ? 135 : parseInt(angle, 10),
         pos: pos === '' ? 'center' : pos,
         opacity: op,
         text: sanitizeKey('step_bg_text', get(src, 'step_bg_text')),
         mobile: mob
      };
   }

   function alpha(op) {
      var s = (op / 100).toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
      return s === '' ? '0' : s;
   }

   function colorCss(h, op) {
      if (op >= 100) return h;
      return 'rgba(' + parseInt(h.substr(1, 2), 16) + ',' + parseInt(h.substr(3, 2), 16) + ',' + parseInt(h.substr(5, 2), 16) + ',' + alpha(op) + ')';
   }

   function gradientCss(r) {
      if (r.kind === 'solid') return '';
      var p = r.stops.map(function (s) { return colorCss(s[0], r.opacity) + ' ' + s[1] + '%'; }).join(',');
      if (r.kind === 'radial') return 'radial-gradient(ellipse at ' + r.pos + ',' + p + ')';
      return 'linear-gradient(' + r.angle + 'deg,' + p + ')';
   }

   function rgb(h, op) {
      if (op === undefined) op = 100;
      var a = op / 100;
      return [1, 3, 5].map(function (i) { return a * parseInt(h.substr(i, 2), 16) + (1 - a) * 255; });
   }

   function luminance(c3) {
      var l = c3.map(function (c) {
         c = c / 255;
         return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
      });
      return 0.2126 * l[0] + 0.7152 * l[1] + 0.0722 * l[2];
   }

   function samples(r) {
      if (r.kind === 'image') {
         // The picture is unknown: the overlay over black and over white are the worst cases.
         var a = r.opacity / 100, h = r.stops[0][0];
         return [[1, 3, 5].map(function (i) { return a * parseInt(h.substr(i, 2), 16); }), rgb(h, r.opacity)];
      }
      var rgbs = r.stops.map(function (s) { return rgb(s[0], r.opacity); });
      if (rgbs.length < 2) return rgbs;
      var out = [];
      for (var i = 0; i < rgbs.length - 1; i++) {
         for (var j = 0; j < 9; j++) {
            var t = j / 9;
            out.push([
               rgbs[i][0] + (rgbs[i + 1][0] - rgbs[i][0]) * t,
               rgbs[i][1] + (rgbs[i + 1][1] - rgbs[i][1]) * t,
               rgbs[i][2] + (rgbs[i + 1][2] - rgbs[i][2]) * t
            ]);
         }
      }
      out.push(rgbs[rgbs.length - 1]);
      return out;
   }

   /* Round half away from zero to 2 decimals, as PHP round() does. */
   function round2(x) {
      return Math.round(x * 100 + (x >= 0 ? 1e-9 : -1e-9)) / 100;
   }

   function contrast(fg, smp) {
      var lf = luminance(rgb(fg));
      var min = 21;
      smp.forEach(function (s) {
         var lb = luminance(s);
         var ratio = (Math.max(lf, lb) + 0.05) / (Math.min(lf, lb) + 0.05);
         if (ratio < min) min = ratio;
      });
      return round2(min);
   }

   function autoText(smp) {
      return contrast('#ffffff', smp) > contrast('#111827', smp) ? '#ffffff' : '#111827';
   }

   function textColor(r, smp) {
      if (r.text === '') return '';
      if (r.text !== 'auto') return r.text;
      return autoText(smp || samples(r));
   }

   function css(rows, prefix, opts) {
      if (!Array.isArray(rows) || !rows.length) return '';
      var form0 = rows[0];
      var painted = [];
      var count = 0;
      for (var i = 1; i < rows.length; i++) {
         var row = rows[i];
         if (get(row, 'type') !== 'step') continue;
         count++;
         var n = parseInt(get(row, 'step'), 10);
         if (!(n >= 1)) n = count;
         var r = resolve(row, form0, opts);
         if (r) painted.push([prefix + '[data-step="step-' + n + '-efb"]', r]);
      }
      if (count > 0) {
         var rf = resolve({}, form0, opts);
         if (rf) painted.push([prefix + '#efb-final-step', rf]);
      }
      if (!painted.length) return '';

      var fgRules = function (s, fg) { return s + '{color:' + fg + '}' + s + ' :is(' + TEXT_SEL + '){color:' + fg + '!important}'; };
      var bef = painted.map(function (p) { return p[0] + '::before'; }).join(',');
      var out = painted.map(function (p) { return p[0]; }).join(',') + '{position:relative;isolation:isolate;border-radius:.75rem;padding:1rem .75rem!important}';
      out += bef + '{content:"";position:absolute;inset:0;z-index:-1;border-radius:inherit;pointer-events:none;animation:efb-sbg-in .4s ease-out both}';
      out += '@keyframes efb-sbg-in{from{opacity:0}to{opacity:1}}';
      var mobile = '';
      var printFg = [];
      painted.forEach(function (p) {
         var s = p[0], r = p[1];
         var base = colorCss(r.stops[0][0], r.opacity);
         var grad = gradientCss(r);
         if (r.kind === 'image') {
            var im = r.image, layer = 'linear-gradient(' + base + ',' + base + ')';
            out += s + '::before{background-image:' + layer + ',url("' + im.url + '");background-size:auto,' + im.size + ';background-position:center,' + im.focal + ';background-repeat:no-repeat}';
            if (im.fixed) out += '@media (min-width:768px) and (hover:hover){' + s + '::before{background-attachment:scroll,fixed}}';
            if (im.url_m !== '' && r.mobile === '') mobile += s + '::before{background-image:' + layer + ',url("' + im.url_m + '")}';
         } else {
            out += s + '::before{background-color:' + base + (grad !== '' ? ';background-image:' + grad : '') + '}';
         }
         var smp = samples(r);
         var fg = textColor(r, smp);
         if (fg !== '') {
            out += r.mobile === 'none' ? '@media (min-width:768px){' + fgRules(s, fg) + '}' : fgRules(s, fg);
            printFg.push(s + ',' + s + ' :is(' + TEXT_SEL + ')');
         }
         if (r.mobile === 'none') {
            mobile += s + '::before{display:none}' + s + '{padding:0 2%!important;border-radius:0}';
         } else if (r.mobile === 'solid') {
            mobile += s + '::before{background-image:none;background-color:' + base + '}';
            if (r.text === 'auto') {
               var fg2 = autoText([rgb(r.stops[0][0], r.opacity)]);
               if (fg2 !== fg) mobile += fgRules(s, fg2);
            }
         }
      });
      if (mobile !== '') out += '@media (max-width:767.98px){' + mobile + '}';
      out += '@media (prefers-reduced-motion:reduce){' + bef + '{animation:none}}';
      out += '@media (forced-colors:active){' + bef + '{display:none}}';
      out += '@media print{' + bef + '{display:none}' + (printFg.length ? printFg.join(',') + '{color:#000!important}' : '') + '}';
      return out;
   }

   /**
    * F19 phase 2: the one-click fix of a picture whose text is hard to read. The lowest overlay strength (a multiple
    * of 5, at least the current one) that gives the text colour 4.5:1 over any picture, with that colour; or null.
    * text '' or 'auto' tries both automatic colours and keeps the one that needs the lighter overlay.
    */
   function overlayFix(ov, op, text) {
      ov = hex(ov) || '#000000';
      var start = Math.max(0, Math.min(100, Math.ceil((parseInt(op, 10) || 0) / 5) * 5));
      var fgs = text && text !== 'auto' ? [hex(text)] : ['#ffffff', '#111827'];
      var best = null;
      fgs.forEach(function (fg) {
         if (!fg) return;
         for (var o = start; o <= 100; o += 5) {
            if (contrast(fg, samples({ kind: 'image', opacity: o, stops: [[ov, 0]] })) >= 4.5) {
               if (!best || o < best.op) best = { op: o, text: fg };
               return;
            }
         }
      });
      return best;
   }

   /**
    * P2 review B31: when the overlay's own colour cannot reach 4.5:1 for the text at any strength, the overlay that can:
    * a light one for dark custom text, a dark one otherwise. {ov, op, text} or null (then only "readable text" helps).
    */
   function overlaySwap(ov, op, text) {
      var fg = text && text !== 'auto' ? hex(text) : '';
      var cand = fg && luminance(rgb(fg)) < 0.18 ? '#ffffff' : '#000000';
      if (cand === (hex(ov) || '#000000')) return null;
      var f = overlayFix(cand, 0, text);
      return f ? { ov: cand, op: f.op, text: f.text } : null;
   }

   /* P2 review B32: the overlay strength a new picture starts with: the lowest that is readable on any picture with
    * automatic text (55 for the default black overlay; the stored default when nothing is set stays 40). */
   var NEW_OVERLAY_OP = (overlayFix('#000000', 40, 'auto') || { op: 40 }).op;

   /* QA r6 G4-1: the phone copy of a wp.media picture: medium_large, else large up to 1200 px; never under 600 px ('' = none). */
   function phoneSize(sz) {
      var ok = function (s, max) { return s && s.url && +s.width >= 600 && +s.width <= max ? s.url : ''; };
      sz = sz || {};
      return ok(sz.medium_large, 1e9) || ok(sz.large, 1200);
   }

   var core = {
      KEYS: KEYS, phoneSize: phoneSize, hex: hex, int: int, url: url, focal: focal, overlayFix: overlayFix, overlaySwap: overlaySwap, NEW_OVERLAY_OP: NEW_OVERLAY_OP, parseStops: parseStops, stopsString: stopsString, sanitizeKey: sanitizeKey,
      resolve: resolve, colorCss: colorCss, gradientCss: gradientCss, rgb: rgb, luminance: luminance,
      samples: samples, contrast: contrast, autoText: autoText, textColor: textColor, css: css
   };

   if (typeof module !== 'undefined' && module.exports) module.exports = core;
   if (!root || !root.document) return;

   /* ---- builder ------------------------------------------------------- */

   var define = function (name, value) {
      if (typeof root[name] === 'undefined') {
         Object.defineProperty(root, name, { value: value, writable: true, configurable: true });
      }
   };

   var PRESETS = [
      { type: 'linear', angle: '135', stops: '#f8fafc 0,#e2e8f0 100' },
      { type: 'linear', angle: '135', stops: '#e0f2fe 0,#c7d2fe 100' },
      { type: 'linear', angle: '135', stops: '#ecfdf5 0,#a7f3d0 100' },
      { type: 'linear', angle: '135', stops: '#fff7ed 0,#fecdd3 100' },
      { type: 'linear', angle: '135', stops: '#0369a1 0,#4338ca 100', text: 'auto' },
      { type: 'linear', angle: '135', stops: '#c2410c 0,#be185d 100', text: 'auto' },
      { type: 'linear', angle: '160', stops: '#0f172a 0,#334155 100', text: 'auto' },
      { type: 'radial', pos: 'center', stops: '#fef9c3 0,#fde68a 60,#fdba74 100' }
   ];
   var NAMED = {
      primary: '#0d6efd', success: '#198754', secondary: '#6c757d', danger: '#ff455f', warning: '#e9c31a', info: '#31d2f2',
      light: '#fbfbfb', darkb: '#202a8d', labelEfb: '#898aa9', d: '#83859f', pinkEfb: '#ff4b93', white: '#ffffff', dark: '#212529', muted: '#777777'
   };

   /* efb_var.text holds esc_html__() output (an apostrophe arrives as &#039;): T() decodes it once, and every place
      that writes it escapes once (esc() for markup, textContent / confirm() for text). */
   var dec = function (s) { return String(s).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&'); };
   var T = function (k, fb) {
      var t = root.efb_var && root.efb_var.text ? root.efb_var.text[k] : undefined;
      return typeof t === 'string' && t !== '' ? dec(t) : fb;
   };
   var esc = function (s) {
      return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
   };
   var rowsEfb = function () { return typeof valj_efb !== 'undefined' && Array.isArray(valj_efb) ? valj_efb : null; };

   /* What the site's plan lets the builder show: gradients (Free Plus) and the mobile override (Pro). */
   var planOpts = function () {
      var proNow = typeof pro_efb !== 'undefined' && pro_efb === true;
      var gradient = typeof efb_capability_available_efb === 'function' ? !!efb_capability_available_efb('setting:step_bg_gradient', proNow) : proNow;
      var mobile = typeof efbHasMobileProAccessEfb === 'function' ? !!efbHasMobileProAccessEfb() : false;
      var image = typeof efb_capability_available_efb === 'function' ? !!efb_capability_available_efb('setting:step_bg_image', proNow) : proNow;
      return { gradient: gradient, mobile: mobile, image: image };
   };
   var mobileView = function () { return typeof currentViewEfb !== 'undefined' && currentViewEfb === 'mobile'; };

   var labelHex = function (cls) {
      var s = String(cls || '').trim();
      var at = s.indexOf('colorDEfb-');
      if (at !== -1) { var h = hex('#' + s.slice(at + 10).replace(/[^0-9a-fA-F]/g, '').slice(0, 6)); if (h) return h; }
      var name = s.replace(/^(btn-outline-|btn-|text-|bg-|border-)/, '');
      return NAMED[name] || '#212529';
   };

   /* The inline paint of a canvas step header: '' for a step without a background, so the
      canvas markup of an old form is unchanged. */
   function canvasAttr(iVJ) {
      var rows = rowsEfb();
      if (!rows || !rows[iVJ] || rows[iVJ].type !== 'step') return '';
      var r = resolve(rows[iVJ], rows[0], planOpts());
      if (!r) return '';
      if (mobileView() && r.mobile === 'none') return '';
      if (mobileView() && r.mobile === 'solid') r = Object.assign({}, r, { kind: 'solid', stops: [r.stops[0]] });
      var fg = textColor(r);
      var style = summary(r) + 'border-radius:.5rem;' + (fg ? '--efb-sbg-fg:' + fg + ';' : '');
      return ' data-efb-sbg="1"' + (fg ? ' data-efb-sbg-fg="1"' : '') + ' style="' + style + '"';
   }

   /* Repaint every step header on the canvas (after an edit, "use for all steps", or a view switch). */
   function paintCanvas() {
      var rows = rowsEfb();
      if (!rows) return;
      rows.forEach(function (row, i) {
         if (i === 0 || row.type !== 'step') return;
         var sec = document.querySelector('section[data-tag="steps"][data-step="' + String(row.id_).replace(/"/g, '') + '"]');
         if (!sec) return;
         sec.removeAttribute('data-efb-sbg');
         sec.removeAttribute('data-efb-sbg-fg');
         sec.removeAttribute('style');
         var a = canvasAttr(i);
         var m = /data-efb-sbg="1"( data-efb-sbg-fg="1")? style="([^"]*)"/.exec(a);
         if (!m) return;
         sec.setAttribute('data-efb-sbg', '1');
         if (m[1]) sec.setAttribute('data-efb-sbg-fg', '1');
         sec.setAttribute('style', m[2]);
      });
   }

   function previewCss() {
      var rows = rowsEfb();
      return rows ? css(rows, '.efb-sbg-preview fieldset.steps-efb', planOpts()) : '';
   }

   function ensureBuilderCss() {
      if (document.getElementById('efb-sbg-builder-css')) return;
      var st = document.createElement('style');
      st.id = 'efb-sbg-builder-css';
      st.textContent = 'section[data-efb-sbg-fg] [id$="_lab"],section[data-efb-sbg-fg] [id$="-des"]{color:var(--efb-sbg-fg)!important}'
         + '.efb-sbg-panel .efb-sbg-bar{height:28px;border-radius:.5rem;border:1px solid #d0d4e4}'
         + '.efb-sbg-panel .efb-sbg-swatch{width:34px;height:34px;border-radius:.5rem;border:1px solid #d0d4e4;padding:0}'
         + '.efb-sbg-panel .efb-sbg-swatch[aria-pressed="true"]{outline:2px solid #4636f1;outline-offset:2px}'
         + '.efb-sbg-panel .efb-sbg-modes .btn[aria-checked="true"]{background:#4636f1;color:#fff}'
         + '.efb-sbg-panel input[type=color]{width:42px;height:32px;padding:2px}'
         + '.efb-sbg-panel .efb-sbg-stop input[type=number]{width:70px}'
         + '.efb-sbg-panel .efb-sbg-pic{height:120px;position:relative;cursor:crosshair}'
         + '.efb-sbg-panel .efb-sbg-dot{position:absolute;width:16px;height:16px;margin:-8px;border-radius:50%;border:2px solid #fff;box-shadow:0 0 0 2px #000;pointer-events:none}';
      document.head.appendChild(st);
   }

   function modeOf(row) {
      var t = sanitizeKey('step_bg_type', get(row, 'step_bg_type'));
      if (t === '') return 'inherit';
      if (t === 'linear' || t === 'radial') return 'gradient';
      return t;
   }

   function summary(r) {
      if (!r) return '';
      if (r.kind === 'image' && r.image) {
         // In a style attribute: single quotes (a sanitized URL has none).
         var c = colorCss(r.stops[0][0], r.opacity);
         return 'background-image:linear-gradient(' + c + ',' + c + "),url('" + r.image.url + "');background-size:auto," + r.image.size + ';background-position:center,' + r.image.focal + ';background-repeat:no-repeat;';
      }
      var g = gradientCss(r);
      return 'background-color:' + colorCss(r.stops[0][0], r.opacity) + ';' + (g ? 'background-image:' + g + ';' : '');
   }

   /* The fix offered when the overlay's colour cannot help (B31): the overlay that can, else automatic text. */
   function imgSwapBtn(row, r, fixBtn) {
      var sw = overlaySwap(r.stops[0][0], r.opacity, row.step_bg_text);
      if (sw) return fixBtn('fixovdark', sw.ov === '#ffffff' ? T('sbgFixOverlayLight', 'Use a light overlay') : T('sbgFixOverlayDark', 'Use a dark overlay'));
      return row.step_bg_text && row.step_bg_text !== 'auto' ? fixBtn('fixtext', T('sbgFixText', 'Use readable text')) : '';
   }

   function contrastHtml(row) {
      var rows = rowsEfb();
      var r = resolve(row, rows[0], planOpts());
      if (!r) return '';
      var smp = samples(r);
      var fg = textColor(r, smp) || labelHex(row.label_text_color);
      var ratio = contrast(fg, smp);
      var shown = (Math.floor(ratio * 10) / 10).toFixed(1);
      var fixBtn = function (act, label) { return ' <button type="button" class="efb btn btn-sm btn-outline-primary py-0 ms-1" data-efb-sbg="' + act + '" id="efbSbgFix_' + act + '">' + esc(label) + '</button>'; };
      var dark = '';
      // F19 phase 2: contrast is measured on a white page; a see-through background on a dark theme reads otherwise.
      if (r.kind !== 'image' && r.opacity < 100) dark = '<div class="efb text-muted mt-1"><i class="efb bi-moon"></i> ' + esc(T('sbgDarkNote', 'On a theme with a dark page, a see-through background looks darker than here.')) + fixBtn('fixsolid', T('sbgFixSolid', 'Make it solid')) + '</div>';
      if (ratio >= 4.5) return '<i class="efb bi-check-circle text-success"></i> ' + esc(T('sbgContrastOk', 'Contrast %s:1 — easy to read').replace('%s', shown)) + dark;
      if (r.kind === 'image') {
         var f = overlayFix(r.stops[0][0], r.opacity, row.step_bg_text);
         return '<i class="efb bi-exclamation-triangle text-danger"></i> ' + esc(T('sbgImgContrastLow', 'Text may be hard to read on some parts of the picture (contrast %s:1, at least 4.5:1 is needed).').replace('%s', shown))
            + (f ? fixBtn('fixov', T('sbgFixOverlay', 'Make the overlay stronger (%s)').replace('%s', String(f.op) + '%')) : imgSwapBtn(row, r, fixBtn));
      }
      var auto = autoText(smp);
      var autoOk = contrast(auto, smp) >= 4.5;
      return '<i class="efb bi-exclamation-triangle text-danger"></i> ' + esc(T('sbgContrastLow', 'Text may be hard to read: contrast %s:1, at least 4.5:1 is needed. Choose “Automatic” text color or change the background.').replace('%s', shown))
         + (autoOk && row.step_bg_text !== 'auto' ? fixBtn('fixtext', T('sbgFixText', 'Use readable text')) : '') + dark;
   }

   function inner(indx) {
      var rows = rowsEfb();
      var row = rows[indx];
      var mode = modeOf(row);
      var opts = planOpts();
      var lockG = !opts.gradient;
      var lockI = !opts.image;
      var gem = '<i class="efb bi-gem text-warning mx-1" aria-hidden="true"></i>';
      var id = 'efbSbg';
      var modeBtn = function (v, label, locked) {
         return '<button type="button" role="radio" class="efb btn btn-sm btn-outline-secondary" data-efb-sbg="mode" data-v="' + v + '" aria-checked="' + (mode === v) + '" id="' + id + 'Mode_' + v + '">' + esc(label) + (locked ? gem : '') + '</button>';
      };
      var h = '<label class="efb form-label mt-3 mb-1 efb d-block" id="' + id + 'TitleEl"><i class="efb bi-palette fs-7 ' + (typeof iconMarginGlobal !== 'undefined' ? iconMarginGlobal : 'me-2') + '"></i>' + esc(T('sbgTitle', 'Step background')) + '</label>';
      h += '<div class="efb btn-group efb-sbg-modes flex-wrap mb-2" role="radiogroup" aria-labelledby="' + id + 'TitleEl">'
         + modeBtn('inherit', T('sbgInherit', 'Form default'))
         + modeBtn('none', T('sbgNone', 'None'))
         + modeBtn('solid', T('sbgSolid', 'Solid color'))
         + modeBtn('gradient', T('sbgGradient', 'Gradient'), lockG)
         + modeBtn('image', T('sbgImage', 'Picture'), lockI)
         + '</div>';

      var r = resolve(row, rows[0], opts);
      if (mode === 'inherit') {
         var d = resolve({}, rows[0], opts);
         h += d ? '<div class="efb d-flex align-items-center gap-2 mb-2"><span class="efb efb-sbg-bar flex-grow-1" style="' + summary(d) + '"></span></div><small class="efb text-muted d-block mb-2">' + esc(T('sbgInheritHint', 'This step uses the form default.')) + '</small>'
            : '<small class="efb text-muted d-block mb-2">' + esc(T('sbgInheritNone', 'No form default is set. Use “Use for all steps” to set one.')) + '</small>';
      }
      if (mode === 'solid' || mode === 'gradient') {
         h += '<div class="efb efb-sbg-bar mb-2" id="' + id + 'BarEl" style="' + summary(r) + '"></div>';
      }
      if (mode === 'solid') {
         h += '<label for="' + id + 'ColorEl" class="efb form-label mb-1 me-2">' + esc(T('sbgSolid', 'Solid color')) + '</label>'
            + '<input type="color" id="' + id + 'ColorEl" data-efb-sbg="color" value="' + (hex(row.step_bg_color) || '#e0f2fe') + '"><br>';
      }
      if (mode === 'gradient') {
         var type = sanitizeKey('step_bg_type', row.step_bg_type);
         h += '<label for="' + id + 'TypeEl" class="efb form-label mb-1">' + esc(T('sbgGradient', 'Gradient')) + '</label>'
            + '<select id="' + id + 'TypeEl" data-efb-sbg="gtype" class="efb form-select efb border-d rounded-4 mb-2">'
            + '<option value="linear"' + (type === 'linear' ? ' selected' : '') + '>' + esc(T('sbgLinear', 'Linear')) + '</option>'
            + '<option value="radial"' + (type === 'radial' ? ' selected' : '') + '>' + esc(T('sbgRadial', 'Radial')) + '</option></select>';
         if (type === 'radial') {
            var pos = sanitizeKey('step_bg_pos', row.step_bg_pos) || 'center';
            h += '<label for="' + id + 'PosEl" class="efb form-label mb-1">' + esc(T('sbgCenter', 'Center point')) + '</label><select id="' + id + 'PosEl" data-efb-sbg="pos" class="efb form-select efb border-d rounded-4 mb-2">'
               + [['center', 'sbgPosCenter', 'Center'], ['top', 'sbgPosTop', 'Top'], ['bottom', 'sbgPosBottom', 'Bottom'], ['left', 'sbgPosLeft', 'Left'], ['right', 'sbgPosRight', 'Right']]
                  .map(function (o) { return '<option value="' + o[0] + '"' + (pos === o[0] ? ' selected' : '') + '>' + esc(T(o[1], o[2])) + '</option>'; }).join('')
               + '</select>';
         } else {
            var ang = sanitizeKey('step_bg_angle', row.step_bg_angle) || '135';
            h += '<label for="' + id + 'AngleEl" class="efb form-label mb-1">' + esc(T('sbgAngle', 'Angle')) + '</label>'
               + '<div class="efb d-flex align-items-center gap-2 mb-2"><input type="range" min="0" max="360" step="1" id="' + id + 'AngleEl" data-efb-sbg="angle" value="' + ang + '" class="efb form-range flex-grow-1">'
               + '<input type="number" min="0" max="360" id="' + id + 'AngleNumEl" data-efb-sbg="angle" value="' + ang + '" class="efb form-control efb border-d rounded-4" style="width:80px" aria-label="' + esc(T('sbgAngle', 'Angle')) + '"></div>';
         }
         var stops = parseStops(row.step_bg_stops);
         h += '<fieldset class="efb mb-2"><legend class="efb form-label fs-7 mb-1">' + esc(T('sbgStops', 'Colors')) + '</legend>';
         stops.forEach(function (s, i) {
            h += '<div class="efb d-flex align-items-center gap-2 mb-1 efb-sbg-stop">'
               + '<input type="color" id="' + id + 'StopC' + i + 'El" data-efb-sbg="stopc" data-i="' + i + '" value="' + s[0] + '" aria-label="' + esc(T('sbgStops', 'Colors')) + ' ' + (i + 1) + '">'
               + '<input type="number" min="0" max="100" id="' + id + 'StopP' + i + 'El" data-efb-sbg="stopp" data-i="' + i + '" value="' + s[1] + '" class="efb form-control efb border-d rounded-4" aria-label="' + esc(T('sbgStopPos', 'Position (%)')) + ' ' + (i + 1) + '">'
               + (stops.length > 2 ? '<button type="button" class="efb btn btn-sm btn-outline-danger" data-efb-sbg="stopdel" data-i="' + i + '" id="' + id + 'StopD' + i + 'El" aria-label="' + esc(T('sbgRemoveStop', 'Remove this color')) + '"><i class="efb bi-x-lg"></i></button>' : '')
               + '</div>';
         });
         h += (stops.length < 5 ? '<button type="button" class="efb btn btn-sm btn-outline-secondary" data-efb-sbg="stopadd" id="' + id + 'StopAddEl"><i class="efb bi-plus-lg"></i> ' + esc(T('sbgAddStop', 'Add color')) + '</button>' : '') + '</fieldset>';
      }
      if (mode === 'image') {
         var img = url(row.step_bg_image);
         h += '<div class="efb efb-sbg-bar efb-sbg-pic mb-2" id="' + id + 'BarEl" data-efb-sbg="focal" role="img" aria-label="' + esc(T('sbgFocalHint', 'Click the part of the picture that must stay in view')) + '" style="' + (r ? summary(r) : '') + '">'
            + (img ? '<span class="efb efb-sbg-dot" style="left:' + (focal(row.step_bg_focal) || '50 50').split(' ')[0] + '%;top:' + (focal(row.step_bg_focal) || '50 50').split(' ')[1] + '%"></span>' : '') + '</div>';
         h += '<div class="efb d-flex flex-wrap gap-2 mb-2"><button type="button" class="efb btn btn-sm btn-primary" data-efb-sbg="pick" id="' + id + 'PickEl"><i class="efb bi-image"></i> ' + esc(img ? T('sbgImgChange', 'Change picture') : T('sbgImgChoose', 'Choose a picture')) + '</button>'
            + (img ? '<button type="button" class="efb btn btn-sm btn-outline-danger" data-efb-sbg="imgdel" id="' + id + 'ImgDelEl"><i class="efb bi-trash"></i> ' + esc(T('sbgImgRemove', 'Remove')) + '</button>' : '') + '</div>';
         h += '<details class="efb mb-2"' + (img && img.indexOf(location.host) === -1 ? ' open' : '') + '><summary class="efb fs-7">' + esc(T('sbgImgPaste', 'Or paste a picture address')) + '</summary>'
            + '<input type="url" inputmode="url" dir="ltr" id="' + id + 'UrlEl" data-efb-sbg="imgurl" class="efb form-control efb border-d rounded-4 mt-1" placeholder="https://…/picture.jpg" value="' + esc(img) + '" aria-describedby="' + id + 'UrlMsgEl">'
            + '<small class="efb d-block text-muted fs-7" id="' + id + 'UrlMsgEl">' + esc(T('sbgImgPasteHelp', 'A .jpg, .png, .gif, .webp or .avif file. From another site it must start with https://.')) + '</small></details>';
         if (img) {
            var fc = (focal(row.step_bg_focal) || '50 50').split(' ');
            var size = sanitizeKey('step_bg_size', row.step_bg_size) || 'cover';
            h += '<label for="' + id + 'SizeEl" class="efb form-label mb-1">' + esc(T('sbgImgSize', 'Picture size')) + '</label><select id="' + id + 'SizeEl" data-efb-sbg="size" class="efb form-select efb border-d rounded-4 mb-2">'
               + '<option value="cover"' + (size === 'cover' ? ' selected' : '') + '>' + esc(T('sbgImgCover', 'Fill the step (may crop)')) + '</option>'
               + '<option value="contain"' + (size === 'contain' ? ' selected' : '') + '>' + esc(T('sbgImgContain', 'Show the whole picture')) + '</option></select>';
            h += '<fieldset class="efb mb-2"><legend class="efb form-label fs-7 mb-1">' + esc(T('sbgFocal', 'Focus point')) + '</legend>'
               + '<div class="efb d-flex align-items-center gap-2"><label for="' + id + 'FocalXEl" class="efb fs-7">' + esc(T('sbgFocalX', 'Across')) + '</label><input type="range" min="0" max="100" step="5" id="' + id + 'FocalXEl" dir="ltr" data-efb-sbg="focalx" value="' + fc[0] + '" class="efb form-range"></div>'
               + '<div class="efb d-flex align-items-center gap-2"><label for="' + id + 'FocalYEl" class="efb fs-7">' + esc(T('sbgFocalY', 'Down')) + '</label><input type="range" min="0" max="100" step="5" id="' + id + 'FocalYEl" data-efb-sbg="focaly" value="' + fc[1] + '" class="efb form-range"></div></fieldset>';
            var ovop = sanitizeKey('step_bg_overlay_op', row.step_bg_overlay_op) || '40';
            h += '<div class="efb d-flex align-items-center gap-2 mb-1"><label for="' + id + 'OvEl" class="efb form-label mb-0">' + esc(T('sbgOverlay', 'Overlay color')) + '</label><input type="color" id="' + id + 'OvEl" data-efb-sbg="ovc" value="' + (hex(row.step_bg_overlay) || '#000000') + '"></div>'
               + '<label for="' + id + 'OvOpEl" class="efb form-label mb-1">' + esc(T('sbgOverlayOp', 'Overlay strength')) + ' <span id="' + id + 'OvOpValEl">' + ovop + '%</span></label>'
               + '<input type="range" min="0" max="100" step="5" id="' + id + 'OvOpEl" data-efb-sbg="ovop" value="' + ovop + '" class="efb form-range mb-2">';
            h += '<div class="efb form-check mb-2"><input type="checkbox" class="efb form-check-input" id="' + id + 'FixedEl" data-efb-sbg="fixed"' + (row.step_bg_fixed === '1' ? ' checked' : '') + '><label class="efb form-check-label" for="' + id + 'FixedEl">' + esc(T('sbgImgFixed', 'Keep the picture still while scrolling (computers only)')) + '</label></div>';
         }
      }
      if (mode === 'solid' || mode === 'gradient' || (mode === 'image' && url(row.step_bg_image))) {
         var op = sanitizeKey('step_bg_opacity', row.step_bg_opacity) || '100';
         if (mode !== 'image') {
         h += '<label for="' + id + 'OpacityEl" class="efb form-label mb-1">' + esc(T('sbgOpacity', 'Opacity')) + ' <span id="' + id + 'OpacityValEl">' + op + '%</span></label>'
            + '<input type="range" min="0" max="100" step="5" id="' + id + 'OpacityEl" data-efb-sbg="opacity" value="' + op + '" class="efb form-range mb-2">';
         }
         var text = sanitizeKey('step_bg_text', row.step_bg_text);
         var tmode = text === '' ? 'keep' : (text === 'auto' ? 'auto' : 'custom');
         h += '<label for="' + id + 'TextEl" class="efb form-label mb-1">' + esc(T('sbgText', 'Text color')) + '</label>'
            + '<div class="efb d-flex align-items-center gap-2 mb-1"><select id="' + id + 'TextEl" data-efb-sbg="text" class="efb form-select efb border-d rounded-4 flex-grow-1">'
            + '<option value="keep"' + (tmode === 'keep' ? ' selected' : '') + '>' + esc(T('sbgTextKeep', 'Keep field colors')) + '</option>'
            + '<option value="auto"' + (tmode === 'auto' ? ' selected' : '') + '>' + esc(T('sbgTextAuto', 'Automatic (readable)')) + '</option>'
            + '<option value="custom"' + (tmode === 'custom' ? ' selected' : '') + '>' + esc(T('sbgTextCustom', 'Custom')) + '</option></select>'
            + (tmode === 'custom' ? '<input type="color" id="' + id + 'TextColorEl" data-efb-sbg="textc" value="' + text + '" aria-label="' + esc(T('sbgText', 'Text color')) + '">' : '') + '</div>';
         h += '<div class="efb fs-7 mb-2" id="' + id + 'ContrastEl" role="status" aria-live="polite">' + contrastHtml(row) + '</div>';
      }
      h += '<div class="efb mb-1 fs-7">' + esc(T('sbgPresets', 'Presets')) + '</div><div class="efb d-flex flex-wrap gap-2 mb-2">';
      PRESETS.forEach(function (p, i) {
         var pr = resolve({ step_bg_type: p.type, step_bg_stops: p.stops, step_bg_angle: p.angle, step_bg_pos: p.pos }, {}, { gradient: true });
         var on = mode === 'gradient' && row.step_bg_stops === p.stops && row.step_bg_type === p.type;
         h += '<button type="button" class="efb efb-sbg-swatch" data-efb-sbg="preset" data-i="' + i + '" id="' + id + 'Preset' + i + 'El" aria-pressed="' + on + '" aria-label="' + esc(T('sbgPreset', 'Preset %s').replace('%s', String(i + 1))) + (lockG ? ' (' + esc(T('upgFtrStepBgGradient', 'Gradient step backgrounds')) + ')' : '') + '" style="' + summary(pr) + '"></button>';
      });
      h += '</div>';
      if (mode !== 'inherit') {
         h += '<button type="button" class="efb btn btn-sm btn-outline-primary mb-2" data-efb-sbg="applyall" id="' + id + 'ApplyAllEl"><i class="efb bi-files"></i> ' + esc(T('sbgApplyAll', 'Use for all steps')) + '</button>';
      }
      if (mode === 'solid' || mode === 'gradient' || mode === 'image') {
         var mob = sanitizeKey('mobile_step_bg', row.mobile_step_bg);
         var mob_html = '<div class="efb efb-mobile-settings-efb' + (mobileView() ? '' : ' d-none') + '"><label for="' + id + 'MobileEl" class="efb form-label mb-1"><i class="efb bi-phone fs-7"></i> ' + esc(T('sbgMobile', 'Background on mobile')) + '</label>'
            + '<select id="' + id + 'MobileEl" data-efb-sbg="mobile" class="efb form-select efb border-d rounded-4 mb-2"' + (opts.mobile ? '' : ' disabled') + '>'
            + '<option value=""' + (mob === '' ? ' selected' : '') + '>' + esc(T('sbgMobileSame', 'Same as desktop')) + '</option>'
            + '<option value="none"' + (mob === 'none' ? ' selected' : '') + '>' + esc(T('sbgMobileNone', 'No background')) + '</option>'
            + '<option value="solid"' + (mob === 'solid' ? ' selected' : '') + '>' + esc(mode === 'image' ? T('sbgMobileOverlay', 'Overlay color only') : T('sbgMobileSolid', 'First color only')) + '</option></select></div>';
         h += typeof efbMobileProControlEfb === 'function' ? efbMobileProControlEfb(mob_html) : mob_html;
      }
      return h;
   }

   /* The section the step settings panel shows (val-efb.js, case "steps"). */
   function panel(indx) {
      var rows = rowsEfb();
      if (!rows || !rows[indx] || rows[indx].type !== 'step') return '';
      ensureBuilderCss();
      return '<div class="efb efb-sbg-panel col-12 px-0" id="efbSbgPanelEl" data-efb-sbg-panel data-indx="' + indx + '">' + inner(indx) + '</div>';
   }

   function rerender(indx, focusId) {
      var p = document.getElementById('efbSbgPanelEl');
      if (!p) return;
      p.innerHTML = inner(indx);
      if (focusId) { var f = document.getElementById(focusId); if (f) f.focus(); }
   }

   function setKey(row, k, v) {
      var s = sanitizeKey(k, v);
      if (s === '') delete row[k]; else row[k] = s;
   }

   function refresh(indx) {
      var rows = rowsEfb();
      var row = rows[indx];
      var r = resolve(row, rows[0], planOpts());
      var bar = document.getElementById('efbSbgBarEl');
      if (bar) bar.setAttribute('style', summary(r));
      var c = document.getElementById('efbSbgContrastEl');
      if (c) c.innerHTML = contrastHtml(row);
      var ov = document.getElementById('efbSbgOpacityValEl');
      if (ov) ov.textContent = (sanitizeKey('step_bg_opacity', row.step_bg_opacity) || '100') + '%';
      var oo = document.getElementById('efbSbgOvOpValEl');
      if (oo) oo.textContent = (sanitizeKey('step_bg_overlay_op', row.step_bg_overlay_op) || '40') + '%';
      paintCanvas();
   }

   var gradientLocked = function () {
      if (planOpts().gradient) return false;
      if (typeof efb_upgrade_prompt_efb === 'function') efb_upgrade_prompt_efb({ feature: 'setting:step_bg_gradient', fallback: 'free_plus', origin: 'field_settings' });
      return true;
   };
   var imageLocked = function () {
      if (planOpts().image) return false;
      if (typeof efb_upgrade_prompt_efb === 'function') efb_upgrade_prompt_efb({ feature: 'setting:step_bg_image', fallback: 'free_plus', origin: 'field_settings' });
      return true;
   };
   /* The media library (wp.media): the "large" size for computers and a smaller one for phones. */
   var pickImage = function (row, indx) {
      if (!root.wp || !root.wp.media) { var u = document.getElementById('efbSbgUrlEl'); if (u) { u.closest('details').open = true; u.focus(); } return; }
      var frame = root.wp.media({ title: T('sbgImgChoose', 'Choose a picture'), library: { type: 'image' }, multiple: false, button: { text: T('sbgImgUse', 'Use this picture') } }); // wp.media writes these with $.text(): plain text
      frame.on('select', function () {
         var a = frame.state().get('selection').first().toJSON();
         var sz = a.sizes || {};
         var big = url((sz.large || sz.full || a).url || '');
         if (!big) { if (typeof alert_message_efb === 'function') alert_message_efb('', esc(T('sbgImgBad', 'This file cannot be used as a background. Choose a .jpg, .png, .gif, .webp or .avif picture.')), 8, 'warning'); return; }
         // The save keeps it only from this site or over https (B30): say so now instead of losing it on save.
         if (!siteOk(big)) { if (typeof alert_message_efb === 'function') alert_message_efb('', esc(T('sbgImgBadUrl', 'This address cannot be used: it must be a .jpg, .png, .gif, .webp or .avif file, and from another site it must start with https://.')), 8, 'warning'); return; }
         row.step_bg_image = big;
         if (!row.step_bg_text) row.step_bg_text = 'auto';
         var small = url(phoneSize(sz));
         if (small && small !== big) row.step_bg_image_m = small; else delete row.step_bg_image_m;
         rerender(indx, 'efbSbgPickEl');
         paintCanvas();
      });
      frame.open();
   };
   /* The save's rule (efb_step_bg_url_site_efb): https, or a host of this site (home, site, uploads; efb_var.sbg_hosts). */
   var siteOk = function (u) {
      var p;
      try { p = new URL(u); } catch (e) { return false; }
      if (p.protocol === 'https:') return true;
      var hosts = (root.efb_var && Array.isArray(root.efb_var.sbg_hosts) && root.efb_var.sbg_hosts.length) ? root.efb_var.sbg_hosts : [location.hostname];
      return hosts.map(function (h) { return String(h).toLowerCase(); }).indexOf(p.hostname.toLowerCase()) !== -1;
   };
   var latin = function (v) {
      return String(v).replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
         .replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); });
   };

   function handle(e) {
      var el = e.target && e.target.closest ? e.target.closest('[data-efb-sbg]') : null;
      if (!el) return;
      var p = el.closest('[data-efb-sbg-panel]');
      if (!p) return;
      var rows = rowsEfb();
      var indx = parseInt(p.getAttribute('data-indx'), 10);
      var row = rows && rows[indx];
      if (!row || row.type !== 'step') return;
      var act = el.getAttribute('data-efb-sbg');
      var isClick = e.type === 'click';
      var isInput = e.type === 'input';
      var clicks = ['mode', 'stopdel', 'stopadd', 'preset', 'applyall', 'pick', 'imgdel', 'focal', 'fixov', 'fixovdark', 'fixtext', 'fixsolid'];
      if (act === 'fixed') { if (e.type !== 'change') return; } else if ((clicks.indexOf(act) !== -1) !== isClick) return;
      var i = parseInt(el.getAttribute('data-i'), 10);
      var stops = parseStops(row.step_bg_stops);
      switch (act) {
         case 'mode': {
            var v = el.getAttribute('data-v');
            if (v === 'gradient' && gradientLocked()) return;
            if (v === 'image' && imageLocked()) return;
            if (v === 'image') {
               // Safe defaults: a dark overlay strong enough for automatic text on any picture (B32); the text colour turns
               // automatic only once a picture is chosen (B33: trying "Picture" changes nothing else).
               row.step_bg_type = 'image';
               if (!hex(row.step_bg_overlay)) row.step_bg_overlay = '#000000';
               if (sanitizeKey('step_bg_overlay_op', row.step_bg_overlay_op) === '') {
                  var f0 = overlayFix(row.step_bg_overlay, 40, row.step_bg_text || 'auto');
                  row.step_bg_overlay_op = String(f0 ? f0.op : NEW_OVERLAY_OP);
               }
               rerender(indx, 'efbSbgMode_image');
               paintCanvas();
               if (!url(row.step_bg_image)) pickImage(row, indx);
               return;
            }
            if (v === 'inherit') KEYS.forEach(function (k) { delete row[k]; });
            else if (v === 'none') row.step_bg_type = 'none';
            else if (v === 'solid') {
               row.step_bg_type = 'solid';
               if (!hex(row.step_bg_color)) row.step_bg_color = stops.length ? stops[0][0] : '#e0f2fe';
            } else {
               row.step_bg_type = row.step_bg_type === 'radial' ? 'radial' : 'linear';
               if (!stops.length) row.step_bg_stops = (hex(row.step_bg_color) || '#e0f2fe') + ' 0,#c7d2fe 100';
               if (row.step_bg_type === 'linear' && sanitizeKey('step_bg_angle', row.step_bg_angle) === '') row.step_bg_angle = '135';
            }
            rerender(indx, 'efbSbgMode_' + v);
            paintCanvas();
            return;
         }
         case 'color': if (!isInput && e.type !== 'change') return; setKey(row, 'step_bg_color', el.value); break;
         case 'pick': pickImage(row, indx); return;
         case 'imgdel': delete row.step_bg_image; delete row.step_bg_image_m; delete row.step_bg_focal; rerender(indx, 'efbSbgPickEl'); paintCanvas(); return;
         case 'imgurl': {
            if (e.type !== 'change') return;
            var msg = document.getElementById('efbSbgUrlMsgEl');
            var u2 = url(el.value);
            if (el.value.trim() !== '' && (u2 === '' || !siteOk(u2))) {
               // Explain, do not block: the old picture stays until the address is fixed.
               if (msg) { msg.textContent = T('sbgImgBadUrl', 'This address cannot be used: it must be a .jpg, .png, .gif, .webp or .avif file, and from another site it must start with https://.'); msg.className = 'efb d-block text-danger fs-7'; }
               el.setAttribute('aria-invalid', 'true');
               return;
            }
            el.removeAttribute('aria-invalid');
            if (u2 === '') { delete row.step_bg_image; } else { row.step_bg_image = u2; if (!row.step_bg_text) row.step_bg_text = 'auto'; }
            delete row.step_bg_image_m;
            rerender(indx, 'efbSbgUrlEl');
            paintCanvas();
            return;
         }
         case 'size': if (e.type !== 'change') return; setKey(row, 'step_bg_size', el.value); break;
         case 'focal': {
            var rc = el.getBoundingClientRect();
            if (!rc.width || !rc.height) return;
            var fx = Math.round(Math.max(0, Math.min(100, (e.clientX - rc.left) / rc.width * 100)) / 5) * 5;
            // background-position is physical (from the left) in every direction: no mirroring (B29).
            var fy = Math.round(Math.max(0, Math.min(100, (e.clientY - rc.top) / rc.height * 100)) / 5) * 5;
            row.step_bg_focal = fx + ' ' + fy;
            rerender(indx, 'efbSbgFocalXEl');
            paintCanvas();
            return;
         }
         case 'focalx': case 'focaly': {
            var cur = (focal(row.step_bg_focal) || '50 50').split(' ');
            var nv = int(latin(el.value), 0, 100);
            if (nv === '') return;
            cur[act === 'focalx' ? 0 : 1] = nv;
            row.step_bg_focal = cur.join(' ');
            var dot = document.querySelector('#efbSbgBarEl .efb-sbg-dot');
            if (dot) { dot.style.left = cur[0] + '%'; dot.style.top = cur[1] + '%'; }
            break;
         }
         case 'ovc': if (!hex(el.value)) return; row.step_bg_overlay = hex(el.value); break;
         case 'ovop': { var o2 = sanitizeKey('step_bg_overlay_op', latin(el.value)); if (o2 === '') return; row.step_bg_overlay_op = o2; break; }
         case 'fixed': if (el.checked) row.step_bg_fixed = '1'; else delete row.step_bg_fixed; break;
         case 'fixov': case 'fixovdark': {
            // The row changes only once a readable result is found (B31).
            var fx2 = act === 'fixovdark' ? overlaySwap(row.step_bg_overlay, row.step_bg_overlay_op || '40', row.step_bg_text)
               : overlayFix(row.step_bg_overlay, row.step_bg_overlay_op || '40', row.step_bg_text);
            if (!fx2) { rerender(indx, 'efbSbgOvOpEl'); return; }
            if (fx2.ov) row.step_bg_overlay = fx2.ov;
            row.step_bg_overlay_op = String(fx2.op);
            row.step_bg_text = row.step_bg_text && row.step_bg_text !== 'auto' ? row.step_bg_text : 'auto';
            rerender(indx, 'efbSbgOvOpEl');
            paintCanvas();
            return;
         }
         case 'fixtext': row.step_bg_text = 'auto'; rerender(indx, 'efbSbgTextEl'); paintCanvas(); return;
         case 'fixsolid': row.step_bg_opacity = '100'; rerender(indx, 'efbSbgOpacityEl'); paintCanvas(); return;
         case 'opacity': {
            var opv = sanitizeKey('step_bg_opacity', latin(el.value));
            if (opv === '') return;
            row.step_bg_opacity = opv;
            break;
         }
         case 'angle': {
            if (!isInput && e.type !== 'change') return;
            var ang = sanitizeKey('step_bg_angle', latin(el.value));
            // An empty or half-typed entry keeps the saved angle; the box gets it back on change.
            if (ang === '') { if (e.type === 'change') el.value = row.step_bg_angle || '135'; return; }
            row.step_bg_angle = ang;
            ['efbSbgAngleEl', 'efbSbgAngleNumEl'].forEach(function (x) { var o = document.getElementById(x); if (o && o !== el) o.value = ang; });
            break;
         }
         case 'gtype': if (e.type !== 'change') return; setKey(row, 'step_bg_type', el.value); if (row.step_bg_type === 'radial' && !row.step_bg_pos) row.step_bg_pos = 'center'; rerender(indx, 'efbSbgTypeEl'); paintCanvas(); return;
         case 'pos': if (e.type !== 'change') return; setKey(row, 'step_bg_pos', el.value); break;
         case 'stopc':
            if (!stops[i] || !hex(el.value)) return;
            stops[i][0] = hex(el.value);
            row.step_bg_stops = stopsString(stops);
            break;
         case 'stopp': {
            if (e.type !== 'change' || !stops[i]) return;
            var n = sanitizeKey('step_bg_opacity', latin(el.value));
            if (n === '') { el.value = stops[i][1]; return; }
            stops[i][1] = parseInt(n, 10);
            row.step_bg_stops = sanitizeKey('step_bg_stops', stopsString(stops));
            rerender(indx, el.id);
            paintCanvas();
            return;
         }
         case 'stopdel':
            if (stops.length <= 2 || !stops[i]) return;
            stops.splice(i, 1);
            row.step_bg_stops = stopsString(stops);
            rerender(indx, 'efbSbgStopAddEl');
            paintCanvas();
            return;
         case 'stopadd': {
            if (stops.length >= 5) return;
            var at = 0, gap = -1;
            for (var j = 0; j < stops.length - 1; j++) { if (stops[j + 1][1] - stops[j][1] > gap) { gap = stops[j + 1][1] - stops[j][1]; at = j; } }
            var a = rgb(stops[at][0]), b = rgb(stops[at + 1][0]);
            var mid = '#' + [0, 1, 2].map(function (k) { return ('0' + Math.round((a[k] + b[k]) / 2).toString(16)).slice(-2); }).join('');
            stops.splice(at + 1, 0, [mid, Math.round((stops[at][1] + stops[at + 1][1]) / 2)]);
            row.step_bg_stops = sanitizeKey('step_bg_stops', stopsString(stops));
            rerender(indx, 'efbSbgStopC' + (at + 1) + 'El');
            paintCanvas();
            return;
         }
         case 'preset': {
            var pr = PRESETS[i];
            if (!pr || gradientLocked()) return;
            row.step_bg_type = pr.type;
            row.step_bg_stops = pr.stops;
            if (pr.angle) row.step_bg_angle = pr.angle;
            if (pr.pos) row.step_bg_pos = pr.pos;
            if (pr.text) row.step_bg_text = pr.text;
            rerender(indx, el.id);
            paintCanvas();
            return;
         }
         case 'text': {
            if (e.type !== 'change') return;
            if (el.value === 'keep') delete row.step_bg_text;
            else if (el.value === 'auto') row.step_bg_text = 'auto';
            else row.step_bg_text = hex(row.step_bg_text) || '#111827';
            rerender(indx, 'efbSbgTextEl');
            paintCanvas();
            return;
         }
         case 'textc': if (!hex(el.value)) return; row.step_bg_text = hex(el.value); break;
         case 'mobile':
            if (e.type !== 'change') return;
            if (typeof efbHasMobileProAccessEfb === 'function' && !efbHasMobileProAccessEfb()) { el.value = row.mobile_step_bg || ''; return; }
            setKey(row, 'mobile_step_bg', el.value);
            break;
         case 'applyall': {
            if (!root.confirm(T('sbgApplyAllConfirm', 'Use this background for every step? Steps with their own background will use it too.'))) return;
            var f0 = rows[0];
            KEYS.forEach(function (k) { if (Object.prototype.hasOwnProperty.call(row, k)) f0[k] = row[k]; else delete f0[k]; });
            rows.forEach(function (r2, x) { if (x > 0 && r2.type === 'step') KEYS.forEach(function (k) { delete r2[k]; }); });
            rerender(indx, 'efbSbgMode_inherit');
            paintCanvas();
            return;
         }
         default: return;
      }
      refresh(indx);
   }

   ['input', 'change', 'click'].forEach(function (t) { document.addEventListener(t, handle); });

   define('efbStepBgCoreEfb', core);
   define('efbStepBgCssEfb', css);
   define('efbStepBgContrastEfb', function (fg, r) { return contrast(fg, samples(r)); });
   define('efbStepBgPanelEfb', panel);
   define('efbStepBgCanvasAttrEfb', canvasAttr);
   define('efbStepBgPaintCanvasEfb', paintCanvas);
   define('efbStepBgPreviewCssEfb', previewCss);
})(typeof window !== 'undefined' ? window : null);
