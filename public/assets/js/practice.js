(function () {
  const arena = document.getElementById('arena');
  if (!arena) return;

  const challengeId = Number(window.PRACTICE_CHALLENGE_ID);
  let challenge = null;
  let attemptId = null;
  let serverOffsetMs = 0;
  let timerId = null;
  let isSubmitting = false;

  function escapeHtml(value) {
    const element = document.createElement('span');
    element.textContent = String(value ?? '');
    return element.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function request(action) {
    return window.arenaFetch('api/practice_start.php', {
      method: 'POST',
      body: JSON.stringify({
        csrf_token: window.CSRF_TOKEN,
        challenge_id: challengeId,
        action
      })
    });
  }

  function formatTimestamp(value) {
    return new Date(value.replace(' ', 'T') + 'Z').getTime();
  }

  function render(data) {
    challenge = data.challenge;
    serverOffsetMs = Date.parse(data.server_time) - Date.now();
    attemptId = data.attempt.id;
    if (!data.attempt.started) {
      arena.innerHTML =
        '<p class="text-sm text-sky-300">' + escapeHtml(challenge.category) + '</p>' +
        '<h1 class="mt-2 text-3xl font-bold">' + escapeHtml(challenge.title) + '</h1>' +
        '<p class="mt-4 text-slate-400">Starting begins an unranked practice timer.</p>' +
        '<button id="startPractice" class="mt-5 rounded-lg bg-sky-500 px-5 py-3 font-bold">Start practice</button>';
      document.getElementById('startPractice').addEventListener('click', start);
      return;
    }
    if (typeof challenge.prompt !== 'string') {
      request('resume').then(render).catch(error => {
        arena.innerHTML = '<p class="text-red-300">' + escapeHtml(error.message) + '</p>';
      });
      return;
    }
    renderActive(data.attempt.started_at);
  }

  async function start() {
    const button = document.getElementById('startPractice');
    button.disabled = true;
    try {
      render(await request('start'));
    } catch (error) {
      button.disabled = false;
      alert(error.message);
    }
  }

  function renderActive(startedAt) {
    let control;
    if (challenge.type === 'mcq') {
      control = (challenge.options || []).map(option =>
        '<label class="block rounded-xl border border-slate-700 p-4">' +
        '<input class="mr-3" type="radio" name="answer" value="' + escapeHtml(option.id) + '">' +
        escapeHtml(option.text) + '</label>'
      ).join('');
    } else if (challenge.type === 'code') {
      control = '<textarea id="codeAnswer" rows="12" class="w-full rounded bg-slate-950 p-4 font-mono" spellcheck="false"></textarea>';
    } else {
      control = '<input id="textAnswer" required maxlength="1000" class="w-full rounded bg-slate-950 p-4" placeholder="Your answer">';
    }
    arena.innerHTML =
      '<p class="text-sm text-sky-300">' + escapeHtml(challenge.category) + ' · ' + escapeHtml(challenge.difficulty) + '</p>' +
      '<h1 class="mt-2 text-3xl font-bold">' + escapeHtml(challenge.title) + '</h1>' +
      '<p class="mt-5 text-lg">' + escapeHtml(challenge.prompt) + '</p>' +
      '<form id="practiceForm" class="mt-6 space-y-3">' + control +
      '<button type="submit" class="w-full rounded-lg bg-sky-500 py-3 font-bold">Submit practice answer</button></form>';
    document.getElementById('practiceForm').addEventListener('submit', event => submit(event, false));
    const started = formatTimestamp(startedAt);
    timerId = setInterval(() => updateTimer(started), 200);
    updateTimer(started);
  }

  function updateTimer(started) {
    const elapsed = Math.max(0, Math.floor((Date.now() + serverOffsetMs - started) / 1000));
    const remaining = Math.max(0, challenge.time_limit_sec - elapsed);
    const timer = document.getElementById('challengeTimer');
    if (timer) timer.textContent = String(Math.floor(remaining / 60)).padStart(2, '0') + ':' + String(remaining % 60).padStart(2, '0');
    if (remaining === 0) {
      clearInterval(timerId);
      submit(null, true);
    }
  }

  async function submit(event, timeout) {
    if (event) event.preventDefault();
    if (isSubmitting) return;
    let answer;
    if (!timeout) {
      if (challenge.type === 'mcq') {
        const selected = arena.querySelector('input[name="answer"]:checked');
        if (!selected) return alert('Select an answer.');
        answer = selected.value;
      } else if (challenge.type === 'code') {
        const source = document.getElementById('codeAnswer').value;
        if (!source.trim()) return alert('Enter source code.');
        answer = {source};
      } else {
        answer = document.getElementById('textAnswer').value;
      }
    }
    isSubmitting = true;
    clearInterval(timerId);
    try {
      const body = {
        csrf_token: window.CSRF_TOKEN,
        challenge_id: challengeId,
        attempt_id: attemptId
      };
      if (timeout) body.timeout = true;
      else body.answer = answer;
      const result = await window.arenaFetch('api/practice_submit.php', {method:'POST', body:JSON.stringify(body)});
      arena.innerHTML =
        '<p class="text-sm text-emerald-300">Unranked practice ' + (result.timed_out ? 'timed out' : 'complete') + '</p>' +
        '<h1 class="mt-2 text-3xl font-bold">' + Math.round(result.accuracy * 100) + '% accuracy</h1>' +
        '<p class="mt-3 text-slate-300">Time: ' + result.time_taken_sec + ' seconds</p>' +
        '<p class="mt-4">Correct answer: ' + escapeHtml(result.correct_answer) + '</p>' +
        '<p class="mt-2 text-slate-300">' + escapeHtml(result.explanation) + '</p>' +
        '<a href="practice.php?id=' + challengeId + '" class="mt-6 inline-block rounded bg-sky-500 px-4 py-2 font-bold">Practice again</a>';
    } catch (error) {
      isSubmitting = false;
      if (timeout && error.message === 'The practice timer has not expired') {
        window.setTimeout(() => submit(null, true), 250);
      } else {
        alert(error.message);
      }
    }
  }

  request('status').then(render).catch(error => {
    arena.innerHTML = '<p class="text-red-300">' + escapeHtml(error.message) + '</p>';
  });
})();
