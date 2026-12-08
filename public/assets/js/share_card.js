(function () {
  window.createSpoilerFreeShareCard = function (accuracy, timeTakenSeconds, score) {
    const accuracyGrid = Math.round(accuracy * 5);
    const squares = Array.from({ length: 5 }, (_, index) => index < accuracyGrid ? '🟩' : '⬜').join('');
    return [
      'Daily Micro-Challenge',
      squares,
      'Time: ' + timeTakenSeconds + 's',
      'Score: ' + score
    ].join('\n');
  };

  window.copyShareCard = async function (accuracy, timeTakenSeconds, score) {
    const card = window.createSpoilerFreeShareCard(accuracy, timeTakenSeconds, score);
    await navigator.clipboard.writeText(card);
    return card;
  };
})();
