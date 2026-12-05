/* Tableau des retards : recherche, filtre par ligne et tri (amélioration progressive). */
(function () {
	'use strict';
	var table = document.getElementById('delays');
	if (!table) return;

	var tbody = table.tBodies[0];
	var q = document.getElementById('q');
	var line = document.getElementById('line');
	var count = document.getElementById('result-count');
	var empty = document.getElementById('no-match');
	var wrap = table.closest('.table-wrap');

	function norm(s) {
		return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
	}

	function applyFilters() {
		var term = norm(q.value.trim());
		var route = line.value;
		var shown = 0;
		Array.prototype.forEach.call(tbody.rows, function (tr) {
			var ok = (!route || tr.dataset.route === route) && (!term || norm(tr.dataset.stop).indexOf(term) !== -1);
			tr.hidden = !ok;
			if (ok) shown++;
		});
		count.innerHTML = '<b>' + shown + '</b> ' + (shown > 1 ? 'résultats' : 'résultat');
		empty.hidden = shown !== 0;
		wrap.hidden = shown === 0;
	}

	q.addEventListener('input', applyFilters);
	line.addEventListener('change', applyFilters);

	var heads = table.tHead.rows[0].cells;
	Array.prototype.forEach.call(heads, function (th, idx) {
		th.tabIndex = 0;
		th.setAttribute('role', 'columnheader');
		function sort() {
			var dir = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
			Array.prototype.forEach.call(heads, function (h) { h.removeAttribute('aria-sort'); });
			th.setAttribute('aria-sort', dir);
			var numeric = th.dataset.sort === 'num';
			var rows = Array.prototype.slice.call(tbody.rows);
			rows.sort(function (a, b) {
				var x = a.cells[idx].dataset.value, y = b.cells[idx].dataset.value;
				var r = numeric ? parseFloat(x) - parseFloat(y) : x.localeCompare(y, 'fr', { numeric: true, sensitivity: 'base' });
				return dir === 'ascending' ? r : -r;
			});
			rows.forEach(function (r) { tbody.appendChild(r); });
		}
		th.addEventListener('click', sort);
		th.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort(); }
		});
	});
})();
