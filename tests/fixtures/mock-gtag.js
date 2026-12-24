(function () {
  var commands = (window.dataLayer || []).map(function (entry) {
    return Array.from(entry);
  });

  window.__askFirstAnalyticsMockCommands = commands;
  var requests = [];

  commands.forEach(function (command) {
    if (window['ga-disable-G-TEST123']) {
      return;
    }
    if (command[0] !== 'event' || command[1] !== 'page_view') {
      return;
    }

    var fields = command[2] || {};
    var request = new URL('https://www.google-analytics.com/g/collect');
    request.searchParams.set('v', '2');
    request.searchParams.set('en', 'page_view');
    request.searchParams.set('dl', fields.page_location || '');
    request.searchParams.set('dt', fields.page_title || '');

    if (fields.page_referrer) {
      request.searchParams.set('dr', fields.page_referrer);
    }

    requests.push(window.fetch(request.toString(), { mode: 'no-cors', keepalive: true }));
  });

  Promise.all(requests).then(function () {
    window.__askFirstAnalyticsMockProcessed = true;
  });
})();

