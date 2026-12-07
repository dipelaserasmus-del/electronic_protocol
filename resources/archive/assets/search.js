/* AR01a: the year's search in the package's index.html, from the disk (file://), no server.
 * The data is window.ARIADNE_REGISTER (assets/register.js). Text is compared folded, as every reader of the package
 * does (docs/ARCHIVE-PACKAGE.md): NFD, marks removed, lower case, final ς as σ. Every word typed must appear. */
(function () {
  'use strict';
  var data = window.ARIADNE_REGISTER;
  if (!data) { return; }
  var col = {};
  data.columns.forEach(function (c, i) { col[c] = i; });
  var fold = function (s) { return String(s || '').normalize('NFD').replace(/\p{Mn}/gu, '').toLowerCase().replace(/ς/g, 'σ'); };
  var $ = function (id) { return document.getElementById(id); };
  var q = $('q'), from = $('from'), to = $('to'), folder = $('folder');
  var table = $('results'), body = table.querySelector('tbody'), summary = $('summary');
  var LIMIT = 500;

  function pad(n) { return ('00000' + n).slice(-Math.max(5, String(n).length)); }
  function dmy(d) { return d ? d.split('-').reverse().join('/') : ''; }
  function cell(tr, text, href) {
    var td = document.createElement('td');
    if (href) { var a = document.createElement('a'); a.href = href; a.textContent = text; td.appendChild(a); } else { td.textContent = text; }
    tr.appendChild(td);
  }

  var last = null;
  function run() {
    var words = fold(q.value).split(/\s+/).filter(Boolean);
    var f = folder.value, a = from.value, b = to.value;
    // the same search again (a «change» when the box loses focus, e.g. while a result is clicked): nothing is rebuilt,
    // or the link being clicked would be replaced under the mouse and the click lost
    var key = JSON.stringify([words, f, a, b]);
    if (key === last) { return; }
    last = key;
    if (!words.length && !f && !a && !b) { table.hidden = true; summary.textContent = ''; return; }
    var hits = data.rows.filter(function (r) {
      if (f && r[col.folder] !== f) { return false; }
      if (a && (!r[col.date] || r[col.date] < a)) { return false; }
      if (b && (!r[col.date] || r[col.date] > b)) { return false; }
      var hay = String(r[col.number]) + ' ' + r[col.search];
      return words.every(function (w) { return hay.indexOf(w) !== -1; });
    });
    body.textContent = '';
    hits.slice(0, LIMIT).forEach(function (r) {
      var tr = document.createElement('tr');
      cell(tr, String(r[col.number]), 'protocols/' + pad(r[col.number]) + '.html');
      cell(tr, dmy(r[col.date]));
      cell(tr, r[col.folder] || '');
      cell(tr, r[col.subject] || '');
      cell(tr, r[col.from_to] || '');
      cell(tr, r[col.files] ? String(r[col.files]) : '');
      body.appendChild(tr);
    });
    table.hidden = hits.length === 0;
    summary.textContent = hits.length === 0 ? 'Κανένα αποτέλεσμα.'
      : hits.length > LIMIT ? hits.length + ' αποτελέσματα· φαίνονται τα πρώτα ' + LIMIT + ': στενέψτε την αναζήτηση.'
      : hits.length + (hits.length === 1 ? ' αποτέλεσμα.' : ' αποτελέσματα.');
  }

  [q, from, to, folder].forEach(function (el) { el.addEventListener('input', run); el.addEventListener('change', run); });
  run();
})();
