/* PowerPub magazine reading controls. No network requests or tracking. */
(function () {
  'use strict';
  function start() {
    // Guides already contain static links: enhance them without replacing
    // their accessible no-JavaScript table of contents.
    document.querySelectorAll('.pp-intake-step-by-step-guide').forEach(function (guide) {
      if (guide.dataset.ppGuideReady) return;
      guide.dataset.ppGuideReady = 'true';
      var links = Array.from(guide.querySelectorAll('.pp-guide-toc a[href^="#"]'));
      links.forEach(function (link) {
        link.addEventListener('click', function (event) {
          var section = document.getElementById(link.hash.slice(1));
          if (!section || !guide.contains(section)) return;
          // srcdoc resolves fragment URLs against the embedding page. Handle
          // this locally so the isolated preview never navigates to its host.
          event.preventDefault();
          section.scrollIntoView({block:'start',behavior:'auto'});
          section.setAttribute('tabindex','-1');
          section.focus({preventScroll:true});
          try { history.replaceState(null,'',link.hash); } catch (_) { /* Opaque preview. */ }
          highlight();
        });
      });
      function highlight() {
        var active = 0;
        links.forEach(function (link, index) {
          var section = document.getElementById(link.hash.slice(1));
          if (section && section.getBoundingClientRect().top <= 120) active = index;
        });
        links.forEach(function (link, index) {
          if (index === active) link.setAttribute('aria-current', 'location');
          else link.removeAttribute('aria-current');
        });
      }
      var queued = false;
      function schedule() {
        if (queued) return;
        queued = true;
        requestAnimationFrame(function () { queued = false; highlight(); });
      }
      window.addEventListener('scroll', schedule, { passive: true });
      window.addEventListener('resize', schedule);
      window.addEventListener('hashchange', schedule);
      highlight();
    });
    document.querySelectorAll('.pp-template-table').forEach(function (table) {
      table.setAttribute('tabindex', '0');
      table.setAttribute('role', 'region');
      table.setAttribute('aria-label', 'Comparison table');
    });
    var magazines = document.querySelectorAll('.pp-template-magazine');
    if (!magazines.length) return;
    var style = document.createElement('style');
    style.textContent = '.pp-reading-tools{position:sticky;top:0;z-index:20;padding:10px 14px;margin:0 0 20px;background:#f8fafc;color:#17233b;border:1px solid #bac8dc;border-radius:8px;font:16px/1.5 system-ui,sans-serif;column-span:all}.pp-reading-tools summary{cursor:pointer;font-weight:700;padding:4px}.pp-reading-tools nav{max-height:30vh;overflow:auto}.pp-reading-tools ol{margin:8px 0;padding-left:24px}.pp-reading-tools a{color:#244fa1;text-decoration:none;display:block;padding:4px 8px;border-radius:4px;overflow-wrap:anywhere}.pp-reading-tools a[aria-current]{background:#dce8ff;color:#102e68;font-weight:700;box-shadow:inset 3px 0 #2457bf}.pp-reading-tools a:focus-visible,.pp-reading-tools summary:focus-visible{outline:3px solid #2457bf;outline-offset:2px}.pp-reading-tools progress{display:block;width:100%;height:6px;margin-top:8px;accent-color:#2457bf}.pp-template-magazine :is(h1,h2,h3,h4,h5,h6){scroll-margin-top:100px}.pp-reading-tools .pp-reading-subsection{margin-left:16px}@media(prefers-color-scheme:dark){.pp-reading-tools{background:#172135;color:#eef3ff;border-color:#526582}.pp-reading-tools a{color:#b9d1ff}.pp-reading-tools a[aria-current]{background:#28416a;color:#fff}}@media print{.pp-reading-tools{display:none}}';
    document.head.appendChild(style);
    magazines.forEach(function (article, articleIndex) {
      if (article.dataset.ppReadingReady) return;
      article.dataset.ppReadingReady = 'true';
      var headings = Array.from(article.querySelectorAll('h2,h3,h4')).filter(function (heading) {
        return heading.textContent.trim() && !heading.closest('[data-pp-slot],.pp-ad,.pp-sponsored');
      });
      var tools = document.createElement('section');
      tools.className = 'pp-reading-tools';
      tools.setAttribute('aria-label', 'Article reading tools');
      var details = document.createElement('details');
      var summary = document.createElement('summary');
      summary.textContent = 'On this page';
      var nav = document.createElement('nav');
      nav.setAttribute('aria-label', 'Table of contents');
      var list = document.createElement('ol');
      var links = [];
      headings.forEach(function (heading, index) {
        var id = heading.id;
        if (!id || document.getElementById(id) !== heading) {
          var base = 'pp-section-' + (articleIndex + 1) + '-' + (index + 1);
          id = base;
          var suffix = 1;
          while (document.getElementById(id)) id = base + '-' + suffix++;
          heading.id = id;
        }
        var item = document.createElement('li');
        if (heading.tagName !== 'H2') item.className = 'pp-reading-subsection';
        var link = document.createElement('a');
        link.setAttribute('href', '#' + encodeURIComponent(id));
        link.textContent = heading.textContent.trim();
        link.addEventListener('click', function (event) {
          // Scroll within sandboxed previews without navigating the parent app.
          event.preventDefault();
          if (window.innerWidth < 650) details.open = false;
          heading.style.scrollMarginTop = (tools.offsetHeight + 16) + 'px';
          heading.scrollIntoView({ block: 'start', behavior: 'auto' });
          heading.setAttribute('tabindex', '-1');
          heading.focus({ preventScroll: true });
          try { history.replaceState(null, '', '#' + encodeURIComponent(id)); } catch (_) { /* Opaque preview origin. */ }
          update();
        });
        links.push(link);
        item.appendChild(link);
        list.appendChild(item);
      });
      if (headings.length) {
        nav.appendChild(list);
        details.appendChild(summary);
        details.appendChild(nav);
        details.open = window.innerWidth >= 650;
        tools.appendChild(details);
      }
      var progress = document.createElement('progress');
      progress.max = 100;
      progress.value = 0;
      progress.setAttribute('aria-label', 'Article reading progress');
      tools.appendChild(progress);
      article.parentNode.insertBefore(tools, article);
      function update() {
        var rect = article.getBoundingClientRect();
        var offset = tools.getBoundingClientRect().bottom + 16;
        var distance = Math.max(1, rect.height - Math.max(1, window.innerHeight - offset));
        progress.value = Math.round(Math.max(0, Math.min(1, (offset - rect.top) / distance)) * 100);
        var active = 0;
        // In magazine columns headings can share a vertical band. Choose the
        // closest passed heading; ties preserve reading order.
        var closest = -Infinity;
        headings.forEach(function (heading, index) {
          heading.style.scrollMarginTop = (tools.offsetHeight + 16) + 'px';
          var top = heading.getBoundingClientRect().top;
          if (top <= offset + 8 && top > closest) { active = index; closest = top; }
        });
        links.forEach(function (link, index) {
          if (index === active) link.setAttribute('aria-current', 'location');
          else link.removeAttribute('aria-current');
        });
      }
      var queued = false;
      function schedule() {
        if (queued) return;
        queued = true;
        requestAnimationFrame(function () { queued = false; update(); });
      }
      window.addEventListener('scroll', schedule, { passive: true });
      var mobile = window.innerWidth < 650;
      window.addEventListener('resize', function () {
        var next = window.innerWidth < 650;
        if (next !== mobile) { details.open = !next; mobile = next; }
        schedule();
      });
      details.addEventListener('toggle', schedule);
      article.addEventListener('load', schedule, true);
      if (typeof ResizeObserver !== 'undefined') new ResizeObserver(schedule).observe(article);
      update();
      if (location.hash) {
        try {
          var target = document.getElementById(decodeURIComponent(location.hash.slice(1)));
          if (target && article.contains(target)) target.scrollIntoView();
        } catch (_) { /* Ignore malformed fragments. */ }
      }
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})();
