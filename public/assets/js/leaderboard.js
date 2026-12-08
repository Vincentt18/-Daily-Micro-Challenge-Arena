(async function () {
  const top10 = document.getElementById('top10');
  const leaderboard = document.getElementById('leaderboard');
  const aroundMe = document.getElementById('aroundMe');
  if (!top10 && !leaderboard) return;
  let pollTimeout = null;
  let refreshInProgress = false;

  async function refresh() {
    if (document.hidden || refreshInProgress) return;
    refreshInProgress = true;
    const activeTab = document.querySelector('#periodTabs [data-active="true"]');
    const period = activeTab?.dataset.period || 'daily';
    const limit = top10 ? 10 : 50;
    try {
      const response = await fetch('api/leaderboard_feed.php?period=' +
        encodeURIComponent(period) + '&limit=' + limit + '&offset=0',
        { headers: { Accept: 'application/json' } });
      const data = await response.json();
      const rows = data.leaderboard || [];
      const target = leaderboard || top10;
      if (!target) return;

      target.innerHTML = rows.length ? rows.map(row =>
        '<div class="flex justify-between rounded-lg bg-slate-800/70 px-4 py-3">' +
          '<span>#' + row.rank_position + ' ' + escapeHtml(row.username) +
            (row.submission_id && period === 'daily'
              ? ' <a class="ml-2 text-xs text-red-300 underline" href="report.php?submission_id=' +
                encodeURIComponent(row.submission_id) + '">Report</a>'
              : '') + '</span>' +
          '<strong>' + row.score + '</strong>' +
        '</div>'
      ).join('') : '<p class="text-slate-400">No submissions yet.</p>';
      if (aroundMe) {
        const nearbyRows = data.around_me || [];
        aroundMe.innerHTML = nearbyRows.length ? nearbyRows.map(row =>
          '<div class="flex justify-between rounded-lg bg-slate-800/70 px-4 py-3">' +
            '<span>#' + row.rank_position + ' ' + escapeHtml(row.username) + '</span>' +
            '<strong>' + row.score + '</strong>' +
          '</div>'
        ).join('') : '<p class="text-slate-400">Play today to see nearby ranks.</p>';
        aroundMe.hidden = nearbyRows.length === 0;
        if (aroundMe.closest('section')) {
          aroundMe.closest('section').hidden = nearbyRows.length === 0;
        }
      }
    } catch (error) {
      const target = leaderboard || top10;
      if (target) target.textContent = 'Leaderboard unavailable.';
    } finally {
      refreshInProgress = false;
    }
  }

  function scheduleRefresh() {
    clearTimeout(pollTimeout);
    if (document.hidden) return;
    pollTimeout = setTimeout(async () => {
      await refresh();
      scheduleRefresh();
    }, 15000);
  }

  function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = String(value);
    return div.innerHTML;
  }

  refresh().finally(scheduleRefresh);
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      clearTimeout(pollTimeout);
      return;
    }
    refresh().finally(scheduleRefresh);
  });

  document.querySelectorAll('#periodTabs [data-period]').forEach((button, index) => {
    if (index === 0) button.dataset.active = 'true';
    button.addEventListener('click', () => {
      document.querySelectorAll('#periodTabs [data-period]').forEach(tab => {
        tab.className = 'rounded-lg bg-slate-800 px-4 py-2';
        tab.dataset.active = 'false';
      });
      button.className = 'rounded-lg bg-sky-500 px-4 py-2 font-bold';
      button.dataset.active = 'true';
      refresh().finally(scheduleRefresh);
    });
  });
})();
