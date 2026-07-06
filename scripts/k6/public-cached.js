import http from 'k6/http';
import { check, fail } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://localhost:8000';
const TARGET_RPS = Number(__ENV.TARGET_RPS || '10000');
const DURATION = __ENV.DURATION || '5m';
const PRE_ALLOCATED_VUS = Number(__ENV.PRE_ALLOCATED_VUS || '200');
const MAX_VUS = Number(__ENV.MAX_VUS || '2000');
const CACHED_P95_MS = __ENV.DINSOS_CAPACITY_CACHED_P95_MS || __ENV.CACHED_P95_MS;
const ERROR_RATE_MAX = __ENV.DINSOS_CAPACITY_ERROR_RATE_MAX || __ENV.ERROR_RATE_MAX;
const P95_THRESHOLD = __ENV.P95_THRESHOLD || `p(95)<${CACHED_P95_MS || 500}`;
const ERROR_RATE_THRESHOLD = __ENV.ERROR_RATE_THRESHOLD || `rate<${ERROR_RATE_MAX || 0.01}`;
const CHECK_RATE_THRESHOLD = __ENV.CHECK_RATE_THRESHOLD || 'rate==1.0';
const REQUIRE_EDGE_HIT = __ENV.REQUIRE_EDGE_HIT === 'true';

assertLoadClaimGuard();

export const options = {
  scenarios: {
    public_cached: {
      executor: 'constant-arrival-rate',
      rate: TARGET_RPS,
      timeUnit: '1s',
      duration: DURATION,
      preAllocatedVUs: PRE_ALLOCATED_VUS,
      maxVUs: MAX_VUS,
    },
  },
  thresholds: {
    http_req_duration: [P95_THRESHOLD],
    http_req_failed: [ERROR_RATE_THRESHOLD],
    checks: [CHECK_RATE_THRESHOLD],
  },
};

const endpoints = [
  '/api/public/dashboard',
  '/api/public/desil',
  '/api/public/difabel',
  '/api/public/privacy-notice',
  '/api/public/reports/aggregate.pdf',
];

export default function () {
  const path = endpoints[__ITER % endpoints.length];
  const response = http.get(`${BASE_URL}${path}`, requestOptions(path));

  check(response, {
    'status is 200': (res) => res.status === 200,
    'public cache header': (res) => publicCacheHeader(res),
    'no edge cookie': (res) => ! responseHasCookie(res),
    'no vary cookie': (res) => ! headerValue(res, 'Vary').toLowerCase().includes('cookie'),
    'edge cache accepted': (res) => edgeCacheAccepted(res),
    'cloudflare trace header': (res) => cloudflareTracePresent(res),
  });
}

function requestOptions(path) {
  return {
    headers: { Accept: path.endsWith('.pdf') ? 'application/pdf' : 'application/json' },
    tags: { endpoint: path },
  };
}

function cacheHeader(response) {
  return headerValue(response, 'Cache-Control');
}

function headerValue(response, name) {
  const expected = name.toLowerCase();
  const entry = Object.entries(response.headers || {}).find(([key]) => key.toLowerCase() === expected);

  return entry ? String(entry[1]) : '';
}

function responseHasCookie(response) {
  return Boolean(headerValue(response, 'Set-Cookie')) || Object.keys(response.cookies || {}).length > 0;
}

function publicCacheHeader(response) {
  const header = cacheHeader(response);

  return header.includes('public')
    && header.includes('s-maxage=')
    && ! header.includes('no-store')
    && ! header.includes('private');
}

function edgeCacheAccepted(response) {
  if (! REQUIRE_EDGE_HIT) {
    return true;
  }

  return ['HIT', 'STALE', 'UPDATING', 'REVALIDATED'].includes(headerValue(response, 'Cf-Cache-Status').toUpperCase());
}

function cloudflareTracePresent(response) {
  return ! REQUIRE_EDGE_HIT || Boolean(headerValue(response, 'Cf-Ray'));
}

function assertLoadClaimGuard() {
  if (TARGET_RPS < 10000) {
    return;
  }

  if (! __ENV.BASE_URL) {
    fail('BASE_URL is required for 10K public cached claim');
  }

  if (! isCloudflareCandidateUrl(__ENV.BASE_URL)) {
    fail('HTTPS non-local BASE_URL is required for 10K public cached claim');
  }

  if (! REQUIRE_EDGE_HIT) {
    fail('REQUIRE_EDGE_HIT=true is required for 10K public cached claim');
  }

  if (! isPositiveNumber(CACHED_P95_MS)) {
    fail('DINSOS_CAPACITY_CACHED_P95_MS is required for 10K public cached claim');
  }

  if (! isRatio(ERROR_RATE_MAX)) {
    fail('DINSOS_CAPACITY_ERROR_RATE_MAX is required for 10K public cached claim');
  }
}

function isPositiveNumber(value) {
  return value !== undefined && Number(value) > 0;
}

function isRatio(value) {
  const number = Number(value);

  return value !== undefined && number >= 0 && number < 1;
}

function isCloudflareCandidateUrl(value) {
  try {
    const url = new URL(value);

    return url.protocol === 'https:'
      && ! isPlaceholderHost(url.hostname)
      && ! isReservedHost(url.hostname)
      && ! isLocalHost(url.hostname)
      && ! isPrivateIpv4(url.hostname)
      && ! isReservedIpv4(url.hostname)
      && ! isPrivateIpv6(url.hostname);
  } catch (_) {
    return false;
  }
}

function isLocalHost(hostname) {
    return ['localhost', '0.0.0.0', '::1', '[::1]'].includes(hostname) || hostname.endsWith('.local');
}

function isPlaceholderHost(hostname) {
  const normalized = hostname.toLowerCase();

  return normalized.includes('tbd') || normalized.includes('placeholder');
}

function isReservedHost(hostname) {
  const normalized = hostname.toLowerCase();
  const suffixes = ['.test', '.invalid', '.localhost'];
  const examples = ['example.com', 'example.org', 'example.net'];

  return suffixes.some((suffix) => normalized.endsWith(suffix))
    || examples.some((host) => normalized === host || normalized.endsWith(`.${host}`));
}

function isPrivateIpv4(hostname) {
  const parts = hostname.split('.').map(Number);

  if (parts.length !== 4 || parts.some((part) => ! Number.isInteger(part) || part < 0 || part > 255)) {
    return false;
  }

  return parts[0] === 10
    || parts[0] === 127
    || (parts[0] === 172 && parts[1] >= 16 && parts[1] <= 31)
    || (parts[0] === 192 && parts[1] === 168)
    || (parts[0] === 169 && parts[1] === 254);
}

function isReservedIpv4(hostname) {
  const parts = hostname.split('.').map(Number);

  if (parts.length !== 4 || parts.some((part) => ! Number.isInteger(part) || part < 0 || part > 255)) {
    return false;
  }

  return parts[0] === 0
    || (parts[0] === 100 && parts[1] >= 64 && parts[1] <= 127)
    || (parts[0] === 192 && [0, 2].includes(parts[1]))
    || (parts[0] === 198 && (parts[1] === 18 || parts[1] === 19 || parts[1] === 51))
    || (parts[0] === 203 && parts[1] === 0 && parts[2] === 113)
    || parts[0] >= 224;
}

function isPrivateIpv6(hostname) {
  const normalized = hostname.toLowerCase().replace(/^\[|\]$/g, '');

  if (! normalized.includes(':')) {
    return false;
  }

  return ['::', '::1'].includes(normalized)
    || normalized.startsWith('fc')
    || normalized.startsWith('fd')
    || /^fe[89ab]/.test(normalized)
    || normalized.startsWith('2001:db8')
    || (normalized.startsWith('::ffff:') && isForbiddenIpv4(normalized.slice(7)));
}

function isForbiddenIpv4(value) {
  return isPrivateIpv4(value) || isReservedIpv4(value);
}
