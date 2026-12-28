/**
 * The one place that talks to the server.
 *
 * Responsibilities kept here so no view ever has to think about them:
 *   - attaches the CSRF token to every write
 *   - replays a request once after a 419 (the server ships a fresh token with it)
 *   - reports a lost session through a single callback
 *   - turns any non-ok envelope into a real Error with the server's message
 *   - marks a failure the application has already explained in plain words, so
 *     that one event never produces two messages saying the same thing
 *   - comes back for an answer when the web server hung up before it was ready
 */

const ENDPOINT = 'api/index.php';

let csrf = '';
let onUnauthorized = () => {};
let onPasswordDue = () => {};
let onDemoted = () => {};

export function setCsrf(token) {
  if (typeof token === 'string' && token) csrf = token;
}

export function getCsrf() {
  return csrf;
}

/**
 * Registered once by the store so a 401 can clear the client state.
 *
 * The handler returns true when it told the person what happened. That is what
 * lets the error below be marked as already announced.
 */
export function setUnauthorizedHandler(handler) {
  onUnauthorized = typeof handler === 'function' ? handler : () => false;
}

/**
 * Registered once by the store. An administrator who sets somebody's password
 * while that person is working leaves their screen one refusal behind: the
 * server answers 403 to everything until a new password is chosen, and the
 * dialog that asks for one has to be told to open.
 */
export function setPasswordDueHandler(handler) {
  onPasswordDue = typeof handler === 'function' ? handler : () => false;
}

/**
 * Registered once by the store. A refusal on an administrator's route means
 * that the account is none any more, and the navigation still offers those
 * screens until somebody asks who it is.
 */
export function setDemotedHandler(handler) {
  onDemoted = typeof handler === 'function' ? handler : () => {};
}

/**
 * Thrown for every failed call; `status` lets callers react to 401/404/422.
 *
 * `announced` means somebody has already been shown a message about this, in
 * the application's own words - the lost session is the case that matters. The
 * server's wording for the same event is written for a developer reading a log
 * ("Not authenticated."), and printing both leaves a person with two notices
 * for one problem, one of which they cannot act on. Anything that turns an
 * error into a message checks this first; see attempt() in toast.js.
 */
export class ApiError extends Error {
  constructor(message, status, payload, announced = false) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.payload = payload ?? null;
    this.announced = announced;
  }
}

/** Works on plain http too, where crypto.randomUUID() does not. */
const newName = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');

/** One exchange with the server. A payload of null is an answer that was no JSON, or none at all (status 0). */
async function exchange(path, method = 'GET', headers = { Accept: 'application/json' }, body = null) {
  let response;
  try {
    response = await fetch(`${ENDPOINT}?r=${encodeURI(path)}`, {
      method,
      credentials: 'same-origin',
      headers,
      body: body === null ? null : JSON.stringify(body),
    });
  } catch {
    return { status: 0, payload: null };
  }
  try {
    return { status: response.status, payload: await response.json() };
  } catch {
    return { status: response.status, payload: null };
  }
}

/** What stands in front of PHP answers with one of these when it will not wait any longer. */
const HUNG_UP = new Set([0, 200, 408, 499, 502, 503, 504, 520, 522, 523, 524, 527]);

/** Nothing hangs up sooner than this. A request that failed faster was refused, or never arrived. */
const SHORTEST_WAIT = 10_000;

/**
 * Comes back for the answer to a request whose connection was cut.
 *
 * Writing a page takes minutes, and the web server or a proxy in front of it
 * often hangs up after one. The server carries on and keeps the answer (see
 * LateAnswer in src/Support), so it is asked for until it is there. Null when
 * the server knows of no such request, or has been silent for half a minute.
 */
async function lateAnswer(name) {
  for (let silent = 0; silent < 10; silent += 1) {
    await new Promise((resolve) => { setTimeout(resolve, 3000); });
    const { payload } = await exchange(`answers/${name}`);
    if (payload?.answer) return { status: payload.answer.status, payload: payload.answer.body };
    if (payload?.pending) silent = -1;
    else if (payload) return null;
  }
  return null;
}

/** Tells the application of a refusal that is about who is asking. True when it has told the person. */
function announce(status, payload, path) {
  if (status === 401 && path !== 'session') return onUnauthorized() === true;
  if (status === 403 && payload?.must_change_password === true) return onPasswordDue() === true;
  if (status === 403 && path.startsWith('admin/')) onDemoted();
  return false;
}

/**
 * @param {string} path   route without a leading slash, e.g. `projects/3/pages/9`
 * @param {object} [options]
 * @param {string} [options.method='GET']
 * @param {object|null} [options.body]
 * @param {boolean} [options.soft=false]  resolve with the payload instead of throwing
 * @param {boolean} [options.retry=true]  internal: guards the single 419 replay
 */
export async function api(path, { method = 'GET', body = null, soft = false, retry = true } = {}) {
  const headers = { Accept: 'application/json' };
  if (body !== null) headers['Content-Type'] = 'application/json';
  if (csrf) headers['X-CSRF-Token'] = csrf;
  // The name the server keeps the answer under. Not for an update, which
  // replaces the server while it runs and is followed by the Updates screen.
  const name = path.startsWith('admin/update/') ? '' : newName();
  if (name) headers['X-CourseForge-Answer'] = name;

  const started = Date.now();
  let answer = await exchange(path, method, headers, body);
  const cutOff = answer.payload === null && HUNG_UP.has(answer.status) && Date.now() - started > SHORTEST_WAIT;
  if (name && (cutOff || answer.payload?.late === true)) {
    answer = await lateAnswer(name) ?? answer;
  }

  const { status, payload } = answer;
  if (status === 0) throw new ApiError('The server could not be reached. Check your connection and try again.', 0, null);
  if (payload === null) throw new ApiError(`The server returned an invalid response (HTTP ${status}).`, status, null);

  setCsrf(payload?.csrf);

  // The 419 body already carries the fresh token, so one silent replay is enough.
  if (status === 419 && retry) {
    return api(path, { method, body, soft, retry: false });
  }
  const announced = announce(status, payload, path);

  if (soft) return payload;
  if (!payload || payload.ok !== true) {
    throw new ApiError(
      payload?.error || `Request failed (HTTP ${status}).`,
      status,
      payload,
      announced,
    );
  }
  return payload;
}

/**
 * Fetches a file and hands it to the browser to save.
 *
 * Fetched rather than linked to: a server that has to refuse then says why in a
 * message, instead of leaving a file on the disk with the refusal in it. The
 * name is the server's, so that it always belongs to what is in the file.
 */
export async function download(path) {
  const response = await fetch(`${ENDPOINT}?r=${encodeURI(path)}`, { credentials: 'same-origin' }).catch(() => null);
  if (!response) throw new ApiError('The server could not be reached. Check your connection and try again.', 0, null);
  const name = /filename\*=UTF-8''([^;]+)/.exec(response.headers.get('Content-Disposition') ?? '')?.[1];
  if (!response.ok || !name) {
    const payload = await response.json().catch(() => null);
    throw new ApiError(payload?.error || `The server returned no file (HTTP ${response.status}).`,
      response.status, payload, announce(response.status, payload, path));
  }
  const link = Object.assign(document.createElement('a'), {
    href: URL.createObjectURL(await response.blob()), download: decodeURIComponent(name),
  });
  document.body.append(link);
  link.click();
  link.remove();
  // Not at once: some browsers read it only after the click has returned.
  setTimeout(() => URL.revokeObjectURL(link.href), 60_000);
}

export const get = (path) => api(path);
export const post = (path, body = {}) => api(path, { method: 'POST', body });
export const put = (path, body = {}) => api(path, { method: 'PUT', body });
export const del = (path, body = {}) => api(path, { method: 'DELETE', body });
