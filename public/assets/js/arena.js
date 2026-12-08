(function () {
  const arena = document.getElementById('arena');
  if (!arena) return;

  let challenge = null;
  let secondsLeft = 0;
  let serverOffsetMs = 0;
  let timerId = null;
  let isSubmitting = false;

  function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = String(value ?? '');
    return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function formatTimestamp(value) {
    return new Date(value.replace(' ', 'T') + 'Z').getTime();
  }

  function renderChallenge(data) {
    challenge = data.challenge;
    serverOffsetMs = Date.parse(data.server_time) - Date.now();

    if (data.attempt.submitted) {
      arena.innerHTML =
        '<h1 class="text-2xl font-bold">' + escapeHtml(challenge.title) + '</h1>' +
        '<p class="mt-4 text-amber-300">You have already submitted today\'s challenge.</p>';
      return;
    }

    if (!data.attempt.started) {
      arena.innerHTML =
        '<p class="text-sm text-sky-300">' + escapeHtml(challenge.category) + '</p>' +
        '<h1 class="mt-2 text-3xl font-bold">' + escapeHtml(challenge.title) + '</h1>' +
        '<p class="mt-5 text-slate-400">Your timer begins when you start. You get one attempt.</p>' +
        '<button id="startChallenge" class="mt-6 w-full rounded-lg bg-sky-500 py-3 font-bold">Start Challenge</button>';
      document.getElementById('startChallenge').addEventListener('click', startChallenge);
      return;
    }

    if (typeof challenge.prompt !== 'string') {
      window.arenaFetch('api/challenge_start.php', {
        method: 'POST',
        body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, action: 'resume' })
      }).then(resumed => {
        serverOffsetMs = Date.parse(resumed.server_time) - Date.now();
        renderChallenge(resumed);
      }).catch(error => {
        arena.innerHTML = '<p class="text-red-300">' + escapeHtml(error.message) + '</p>';
      });
      return;
    }

    renderActiveChallenge(data.attempt.started_at);
  }

  async function startChallenge() {
    const button = document.getElementById('startChallenge');
    button.disabled = true;
    button.textContent = 'Starting…';
    try {
      const data = await window.arenaFetch('api/challenge_start.php', {
        method: 'POST',
        body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, action: 'start' })
      });
      serverOffsetMs = Date.parse(data.server_time) - Date.now();
      if (data.attempt.submitted) {
        renderChallenge(data);
        return;
      }
      renderActiveChallenge(data.attempt.started_at);
    } catch (error) {
      button.disabled = false;
      button.textContent = 'Start Challenge';
      alert(error.message);
    }
  }

  function renderActiveChallenge(startedAt) {
    const answerControl = challenge.type === 'code'
      ? '<label class="block"><span class="mb-2 block text-slate-300">Source code</span>' +
        '<textarea id="codeAnswer" rows="14" class="w-full rounded-lg bg-slate-950 p-4 font-mono text-sm" spellcheck="false" placeholder="// Write your solution"></textarea></label>'
      : (challenge.options || []).map(option =>
        '<label class="block cursor-pointer rounded-xl border border-slate-700 p-4 hover:border-sky-400">' +
          '<input class="mr-3" type="radio" name="answer" value="' + escapeHtml(option.id) + '">' +
          escapeHtml(option.text) +
        '</label>'
      ).join('');

    arena.innerHTML =
      '<p class="text-sm text-sky-300">' + escapeHtml(challenge.category) + ' · ' +
        escapeHtml(challenge.difficulty) + '</p>' +
      '<h1 class="mt-2 text-3xl font-bold">' + escapeHtml(challenge.title) + '</h1>' +
      '<p class="mt-5 text-lg">' + escapeHtml(challenge.prompt) + '</p>' +
      '<form id="answerForm" class="mt-6 space-y-3">' + answerControl +
        '<button class="mt-4 w-full rounded-lg bg-sky-500 py-3 font-bold" type="submit">Submit Answer</button>' +
      '</form>';

    document.getElementById('answerForm').addEventListener('submit', event => submitAnswer(event, false));
    const startTime = formatTimestamp(startedAt);
    timerId = setInterval(() => updateTimer(startTime), 200);
    updateTimer(startTime);
  }

  function updateTimer(startTime) {
    const serverNow = Date.now() + serverOffsetMs;
    const elapsed = Math.max(0, Math.floor((serverNow - startTime) / 1000));
    secondsLeft = Math.max(0, challenge.time_limit_sec - elapsed);
    const timer = document.getElementById('challengeTimer');
    if (timer) {
      timer.textContent =
        String(Math.floor(secondsLeft / 60)).padStart(2, '0') + ':' +
        String(secondsLeft % 60).padStart(2, '0');
    }
    if (secondsLeft === 0) {
      clearInterval(timerId);
      submitAnswer(null, true);
    }
  }

  async function loadComments(challengeId) {
    try {
      const response = await fetch('api/comments.php?challenge_id=' + encodeURIComponent(challengeId), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin'
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(payload.error || 'Could not load comments');
      const container = document.getElementById('comments');
      if (!container) return;
      container.innerHTML = (payload.comments || []).length
        ? payload.comments.map(comment =>
            '<div class="rounded-lg bg-slate-800 p-3">' +
              '<div class="flex items-center justify-between gap-3">' +
                '<strong>' + escapeHtml(comment.username) + '</strong><span class="flex gap-3">' +
                  (Number(comment.can_report) === 1
                    ? '<a class="text-xs text-red-300 underline" href="report.php?comment_id=' +
                      encodeURIComponent(comment.id) + '">Report</a>'
                    : '') +
                  (Number(comment.can_delete) === 1
                    ? '<button class="deleteComment text-xs text-slate-400 underline" data-comment-id="' +
                      escapeHtml(comment.id) + '">Delete</button>'
                    : '') +
                '</span></div>' +
              '<p class="mt-1 text-slate-300">' + escapeHtml(comment.body) + '</p>' +
            '</div>'
          ).join('')
        : '<p class="text-slate-400">No comments yet.</p>';
      if (!container.dataset.actionsBound) {
        container.dataset.actionsBound = 'true';
        container.addEventListener('click', async event => {
          const button = event.target.closest('.deleteComment');
          if (!button || !window.confirm('Delete this comment?')) return;
          try {
            await window.arenaFetch('api/comments.php', {
              method: 'POST',
              body: JSON.stringify({
                csrf_token: window.CSRF_TOKEN,
                action: 'delete',
                challenge_id: challenge.id,
                comment_id: Number(button.dataset.commentId)
              })
            });
            await loadComments(challenge.id);
          } catch (error) {
            alert(error.message);
          }
        });
      }
    } catch (error) {
      const container = document.getElementById('comments');
      if (container) container.textContent = error.message;
    }
  }

  async function submitAnswer(event, isTimeout) {
    if (event) event.preventDefault();
    if (!challenge || isSubmitting) return;

    let answer;
    if (!isTimeout && challenge.type === 'code') {
      const code = arena.querySelector('#codeAnswer')?.value || '';
      if (!code.trim()) {
        alert('Enter source code.');
        return;
      }
      answer = { source: code };
    } else if (!isTimeout) {
      const selected = arena.querySelector('input[name="answer"]:checked');
      if (!selected) {
        alert('Select an answer.');
        return;
      }
      answer = selected.value;
    }

    isSubmitting = true;
    clearInterval(timerId);
    const submitButton = arena.querySelector('button[type="submit"]');
    if (submitButton) {
      submitButton.disabled = true;
      submitButton.textContent = isTimeout ? 'Time expired…' : 'Submitting…';
    }

    try {
      const payload = {
        csrf_token: window.CSRF_TOKEN,
        challenge_id: challenge.id
      };
      if (isTimeout) payload.timeout = true;
      else payload.answer = answer;

      const result = await window.arenaFetch('api/challenge_submit.php', {
        method: 'POST',
        body: JSON.stringify(payload)
      });

      arena.innerHTML =
        '<p class="text-sm text-emerald-300">' + (result.timed_out ? 'Time expired' : 'Challenge complete') + '</p>' +
        '<h1 class="mt-2 text-4xl font-bold">' + result.score + ' points</h1>' +
        '<div class="mt-5 grid grid-cols-3 gap-3">' +
          '<div class="rounded-lg bg-slate-800 p-4"><small>Accuracy</small><strong class="block text-xl">' +
            Math.round(result.accuracy * 100) + '%</strong></div>' +
          '<div class="rounded-lg bg-slate-800 p-4"><small>Time</small><strong class="block text-xl">' +
            result.time_taken_sec + 's</strong></div>' +
          '<div class="rounded-lg bg-slate-800 p-4"><small>Rank</small><strong class="block text-xl">' +
            (result.rank ?? '—') + '</strong></div>' +
        '</div>' +
        '<p class="mt-6 font-bold">Correct answer: ' + escapeHtml(result.correct_answer) + '</p>' +
        '<p class="mt-2 text-slate-300">' + escapeHtml(result.explanation) + '</p>' +
        '<button id="shareCard" class="mt-5 rounded-lg border border-sky-400 px-4 py-2 font-bold text-sky-300">Copy Share Card</button>' +
        '<section class="mt-8"><h2 class="text-xl font-bold">Discussion</h2>' +
        '<div id="comments" class="mt-3 space-y-2"></div>' +
        '<form id="commentForm" class="mt-4 flex gap-2">' +
        '<input id="commentBody" maxlength="1000" required class="min-w-0 flex-1 rounded bg-slate-950 px-3" placeholder="Post a comment">' +
        '<button class="rounded bg-sky-500 px-4 py-2 font-bold">Post</button></form></section>';

      document.getElementById('shareCard').addEventListener('click', async () => {
        try {
          await window.copyShareCard(result.accuracy, result.time_taken_sec, result.score);
          alert('Share card copied.');
        } catch (error) {
          alert(error.message);
        }
      });
      document.getElementById('commentForm').addEventListener('submit', async commentEvent => {
        commentEvent.preventDefault();
        const input = document.getElementById('commentBody');
        try {
          await window.arenaFetch('api/comments.php', {
            method: 'POST',
            body: JSON.stringify({
              csrf_token: window.CSRF_TOKEN,
              challenge_id: challenge.id,
              body: input.value
            })
          });
          input.value = '';
          loadComments(challenge.id);
        } catch (error) {
          alert(error.message);
        }
      });
      loadComments(challenge.id);
    } catch (error) {
      isSubmitting = false;
      if (submitButton) {
        submitButton.disabled = false;
        submitButton.textContent = isTimeout ? 'Retry timeout submission' : 'Submit Answer';
        if (isTimeout) {
          submitButton.onclick = () => submitAnswer(null, true);
        }
      }
      if (isTimeout && error.message === 'The challenge timer has not expired') {
        if (submitButton) submitButton.disabled = true;
        window.setTimeout(() => {
          isSubmitting = false;
          submitAnswer(null, true);
        }, 250);
      } else {
        alert(error.message);
      }
    }
  }

  window.arenaFetch('api/challenge_start.php', {
    method: 'POST',
    body: JSON.stringify({ csrf_token: window.CSRF_TOKEN, action: 'status' })
  }).then(renderChallenge).catch(error => {
    arena.innerHTML =
      '<p class="rounded border border-red-400/30 bg-red-400/10 p-4 text-red-200">' +
      escapeHtml(error.message) + '</p>';
  });
})();
