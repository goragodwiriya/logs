(() => {
  const api = 'logs.php';
  const logEl = document.getElementById('log');
  const fileInput = document.getElementById('file');
  const linesInput = document.getElementById('lines');
  const searchInput = document.getElementById('search');
  const btnClearSearch = document.getElementById('btnClearSearch');
  const btnTail = document.getElementById('btnTail');
  const btnStart = document.getElementById('btnStart');
  const btnStop = document.getElementById('btnStop');
  const btnClear = document.getElementById('btnClear');
  let es = null;
  let lines = [];

  // Persist UI settings (file path and number of lines) in localStorage
  function saveSettings() {
    try {
      if (fileInput) localStorage.setItem('logs.file', fileInput.value || '');
      if (linesInput) localStorage.setItem('logs.lines', linesInput.value || '');
    } catch (e) {
      // ignore storage errors
    }
  }

  function loadSettings() {
    try {
      const f = localStorage.getItem('logs.file');
      const l = localStorage.getItem('logs.lines');
      if (f !== null && fileInput) fileInput.value = f;
      if (l !== null && linesInput) linesInput.value = l;
    } catch (e) {
      // ignore
    }
  }

  function escapeHtml(s) {
    return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function highlightLine(line, query) {
    // First, wrap a leading date/timestamp if present
    const withDate = wrapDate(line);
    if (!query) return withDate;
    // escape query for regex
    const q = query.replace(/[.*+?^${}()|[\\]\\]/g, '\\$&');
    const re = new RegExp(q, 'gi');
    return escapeHtml(withDate).replace(re, match => `<mark>${match}</mark>`);
  }

  // Attempt to detect a date/timestamp at the start of the line and wrap it
  function wrapDate(line) {
    // Common patterns:
    // - 2023-10-22 12:34:56
    // - Oct 22 12:34:56
    // - [22/Oct/2023:12:34:56 +0000]
    // - 2023-10-22T12:34:56Z
    const isoLike = /^(\[[a-zA-Z0-9\.\-:\s]+\])/;
    //const isoLike = /^\s*(\d{4}-\d{2}-\d{2}[T\s]\d{2}:\d{2}:\d{2}(?:,\d+)?Z?)/;
    const apacheLike = /^\s*(\[?\d{1,2}\/\w{3}\/\d{4}:\d{2}:\d{2}:\d{2}(?: [+\-]\d{4})?\]?)/;
    const shortMonth = /^\s*(\w{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2})/;

    let m = line.match(isoLike) || line.match(apacheLike) || line.match(shortMonth);
    if (m) {
      const datePart = m[1];
      const rest = line.slice(m[0].length);
      return `<span class="log-date">${datePart}</span>${rest}`;
    }
    return line;
  }

  function appendLine(line) {
    lines.push(line);
    renderLines();
  }

  function renderLines() {
    const q = (searchInput && searchInput.value) ? searchInput.value.trim() : '';
    // render each line as a div so scrolling to bottom works reliably
    logEl.innerHTML = lines.map(l => `<div class="log-line">${highlightLine(l, q)}</div>`).join('');
    // always scroll to bottom when content updates
    logEl.scrollTop = logEl.scrollHeight;
  }

  async function tail() {
    const count = parseInt(linesInput.value) || 200;
    // persist chosen settings when user tails
    saveSettings();
    const file = (fileInput && fileInput.value) ? encodeURIComponent(fileInput.value) : null;
    try {
      const url = `${api}?action=tail&lines=${count}` + (file ? `&file=${file}` : '');
      const res = await fetch(url);
      const data = await res.json();
      if (data.error) {
        logEl.textContent = 'Error: ' + data.error;
        return;
      }
      lines = [];
      // add a header line
      lines.push(`File: ${data.file}`);
      lines.push('');
      for (const l of data.lines) appendLine(l);
    } catch (err) {
      logEl.textContent = 'Fetch error: ' + err.message;
    }
  }

  function startStream() {
    if (es) return;
    const file = (fileInput && fileInput.value) ? encodeURIComponent(fileInput.value) : null;
    const url = `${api}?action=stream` + (file ? `&file=${file}` : '');
    es = new EventSource(url);
    es.addEventListener('line', e => {
      appendLine(e.data);
    });
    es.addEventListener('ping', e => {
      // heartbeat
    });
    es.onerror = (e) => {
      appendLine('--- stream error or closed ---');
      stopStream();
    };
    btnStart.disabled = true;
    btnStop.disabled = false;
  }

  function stopStream() {
    if (!es) return;
    es.close();
    es = null;
    btnStart.disabled = false;
    btnStop.disabled = true;
  }

  btnTail.addEventListener('click', tail);
  if (fileInput) fileInput.addEventListener('change', saveSettings);
  if (linesInput) linesInput.addEventListener('change', saveSettings);
  btnStart.addEventListener('click', () => {startStream();});
  btnStop.addEventListener('click', stopStream);
  btnClear.addEventListener('click', () => {logEl.textContent = '';});
  btnClear.addEventListener('click', () => {lines = []; renderLines();});

  if (searchInput) {
    searchInput.addEventListener('input', () => {
      renderLines();
    });
  }
  if (btnClearSearch) {
    btnClearSearch.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      renderLines();
      searchInput && searchInput.focus();
    });
  }

  // initial load
  loadSettings();
  tail();
})();
