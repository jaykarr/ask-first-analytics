const trackingHosts = [
  'googletagmanager.com', 'google-analytics.com', 'analytics.google.com',
  'googletagservices.com', 'googleadservices.com', 'doubleclick.net',
  'googlesyndication.com', 'google.com'
];

export function isGoogleTrackingRequest(url) {
  const host = new URL(url).hostname;
  return trackingHosts.some(domain => host === domain || host.endsWith(`.${domain}`));
}

// This is a reviewed wire profile, not a promise about future Google tag versions.
const transportKeys = new Set([
  'v', 'tid', 'gtm', '_p', 'gcs', 'gcd', 'gcu', 'gcut', 'npa', 'dma', 'dma_cps',
  'cid', 'ul', 'sr', 'uaa', 'uab', 'uafvl', 'uamb', 'uam', 'uap', 'uapv', 'uaw',
  'are', 'frm', 'pscdl', '_s', 'sid', 'sct', 'seg', 'dl', 'dt', 'dr', 'en',
  '_fv', '_ss', '_ee', '_et', 'tfd', 'tag_exp', 'richsstsse', 'gap.plf',
  'ngs', '_nsi', 'rcb', '_tu'
]);
const allowedEvents = new Set(['page_view', 'first_visit', 'session_start', 'user_engagement']);

export function collectionEntries(record) {
  const url = new URL(record.url);
  if (!(url.hostname === 'google-analytics.com' || url.hostname.endsWith('.google-analytics.com')) || url.pathname !== '/g/collect') {
    return [];
  }
  const bodies = record.body ? record.body.split(/\r?\n/).filter(Boolean) : [''];
  return bodies.map(body => {
    const entries = new Map();
    for (const [key, value] of [...url.searchParams, ...new URLSearchParams(body)]) {
      if (entries.has(key) && entries.get(key) !== value) {
        throw new Error(`Conflicting wire parameter: ${key}`);
      }
      entries.set(key, value);
    }
    return Object.fromEntries(entries);
  });
}

export function inspectGoogleTraffic(records, { measurementId, approvedPage, canary }) {
  const events = [];
  for (const record of records) {
    if (record.headersUnavailable) throw new Error('Google request headers could not be captured.');
    // Chromium can cancel the unread response after this reviewed no-cors fetch resolves.
    const resolvedOpaqueCollection = record.status === 204 && record.failure === 'net::ERR_ABORTED'
      && record.resourceType === 'fetch' && collectionEntries(record).length > 0
      && record.fetchOutcome?.resolved === true && record.fetchOutcome.type === 'opaque'
      && record.fetchOutcome.status === 0 && record.fetchOutcome.ok === false;
    if (record.blockedReason || record.corsErrorStatus || record.blocked_forbidden_id
      || record.fetchOutcome?.resolved === false
      || (record.failure && !resolvedOpaqueCollection)
      || !((record.status >= 200 && record.status < 300) || record.status === 304)) {
      throw new Error('Google request did not complete successfully; blocked traffic is not qualification.');
    }
    const wire = JSON.stringify([record.url, record.body, record.headers]).toLowerCase();
    if (wire.includes(canary.toLowerCase()) || decodeURIComponent(wire).includes(canary.toLowerCase())) {
      throw new Error('Synthetic sensitive canary was disclosed to Google.');
    }
    if (record.headers.referer) {
      throw new Error('Google request carried an HTTP Referer header.');
    }
    const url = new URL(record.url);
    const isTag = url.hostname === 'www.googletagmanager.com'
      && ['/gtag/js', '/gtag/destination'].includes(url.pathname);
    if (isTag) {
      if (record.method !== 'GET' || record.body) {
        throw new Error('Google tag must use GET with no request body.');
      }
      if (url.searchParams.get('id') !== measurementId) {
        throw new Error('Google tag requested an unexpected destination.');
      }
      const tagKeys = new Set();
      for (const key of url.searchParams.keys()) {
        if (tagKeys.has(key)) throw new Error(`Duplicate tag parameter: ${key}`);
        tagKeys.add(key);
        if (!['id', 'l', 'cx', 'gtm', 'sign'].includes(key)) {
          throw new Error(`Unreviewed tag parameter: ${key}`);
        }
      }
      continue;
    }
    if (!['GET', 'POST'].includes(record.method)) {
      throw new Error('Unreviewed collection request method.');
    }
    const entries = collectionEntries(record);
    if (!entries.length) {
      throw new Error(`Unexpected Google endpoint: ${url.hostname}${url.pathname}`);
    }
    for (const entry of entries) {
      for (const key of Object.keys(entry)) {
        if (!transportKeys.has(key)) {
          throw new Error(`Unreviewed collection parameter: ${key}`);
        }
      }
      if ((entry.ngs !== undefined && entry.ngs !== '1')
        || (entry._nsi !== undefined && entry._nsi !== '1')
        || (entry.rcb !== undefined && !/^(?:[0-9]|1[0-9])$/.test(entry.rcb))
        || (entry._tu !== undefined && entry._tu !== 'wAg')) {
        throw new Error('Unreviewed SDK transport value.');
      }
      if (entry.tid !== measurementId || !allowedEvents.has(entry.en)) {
        throw new Error('Unreviewed collection destination or event.');
      }
      if (entry.dl !== approvedPage.page_location || entry.dt !== approvedPage.page_title || (entry.dr || '') !== '') {
        throw new Error('Collection used unapproved page metadata.');
      }
      if (entry.npa !== '1') {
        throw new Error('Non-personalized advertising restriction missing on collection.');
      }
      events.push(entry);
    }
  }
  return events;
}
