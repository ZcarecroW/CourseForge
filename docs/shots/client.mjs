/** A small client for CourseForge's own API: signs in, keeps the cookie and the security token. */
export class Client {
  constructor(base) { this.base = base.replace(/\/?$/, '/'); this.cookie = ''; this.csrf = ''; }

  async call(method, route, body, again = true) {
    const response = await fetch(`${this.base}api/index.php?r=${route}`, {
      method,
      headers: {
        Accept: 'application/json',
        ...(body ? { 'Content-Type': 'application/json' } : {}),
        ...(this.csrf ? { 'X-CSRF-Token': this.csrf } : {}),
        ...(this.cookie ? { Cookie: this.cookie } : {}),
      },
      body: body ? JSON.stringify(body) : undefined,
    });
    for (const cookie of response.headers.getSetCookie()) this.cookie = cookie.split(';')[0];
    const data = await response.json();
    if (data.csrf) this.csrf = data.csrf;
    if (response.status === 419 && again) return this.call(method, route, body, false);
    if (data.ok !== true) throw new Error(`${method} ${route}: ${response.status} ${data.error}`);
    return data;
  }

  async signIn(username, password) {
    await this.call('GET', 'session');
    return this.call('POST', 'session', { username, password });
  }
}
