import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { createRoot } from 'react-dom/client';
import { api, errorMessage } from './api';
import type { Session } from './api';
import { Workspace } from './workspace';
import './styles.css';

function Wordmark() {
  return (
    <div className="wordmark">
      <svg viewBox="0 0 32 32" width="32" height="32" fill="none" aria-hidden="true">
        <path d="M3 16s5-7 13-7 13 7 13 7-5 7-13 7S3 16 3 16Z" stroke="currentColor" strokeWidth="1.7" />
        <circle cx="16" cy="16" r="3.5" stroke="currentColor" strokeWidth="1.7" />
      </svg>
      <span>Ophthalmology <strong>EMR</strong></span>
    </div>
  );
}

function SignIn({ session, onSignIn }: { session: Session; onSignIn: (session: Session) => void }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setError('');
    try {
      await api.login(String(form.get('email')), String(form.get('password')), session.csrf);
      onSignIn(await api.session());
    } catch (failure) {
      setError(errorMessage(failure));
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="sign-in" id="main">
      <section className="sign-in-intro">
        <h1>Patient charts</h1>
        <p>Review examinations, record findings for each eye, and keep a traceable history of signed records.</p>
        <div className="intro-rule" aria-hidden="true"><span>OD</span><span>OS</span></div>
        <p className="demo-copy">This workspace uses synthetic patients only. Do not enter real patient information.</p>
      </section>
      <form className="sign-in-form panel" onSubmit={(event) => void submit(event)}>
        <h2>Staff sign-in</h2>
        <p className="muted">Use the account and password configured when the demo was initialized.</p>
        <label>Work email<input name="email" type="email" autoComplete="username" required maxLength={180} /></label>
        <label>Password<input name="password" type="password" autoComplete="current-password" required maxLength={256} /></label>
        {error && <p className="notice error" role="alert">{error}</p>}
        <button className="primary" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</button>
      </form>
    </main>
  );
}

function App() {
  const [session, setSession] = useState<Session | null>(null);
  const [error, setError] = useState('');
  const [signingOut, setSigningOut] = useState(false);
  const logoutToken = session?.logoutCsrf;

  useEffect(() => {
    let active = true;
    void api.session().then((data) => { if (active) setSession(data); }, (failure: unknown) => {
      if (active) setError(errorMessage(failure));
    });
    return () => { active = false; };
  }, []);

  async function signOut(token: string) {
    setSigningOut(true);
    setError('');
    try {
      setSession(await api.logout(token));
    } catch (failure) {
      setError(errorMessage(failure));
    } finally {
      setSigningOut(false);
    }
  }

  return (
    <>
      <a className="skip" href="#main">Skip to chart workspace</a>
      <header className="topbar">
        <Wordmark />
        <div className="topbar-end">
          <span className="demo-badge">Synthetic data</span>
          {session?.staff && logoutToken && (
            <div className="identity">
              <span>{session.staff.name}<small>{session.staff.role === 'CLINICIAN' ? 'Clinician' : 'Registrar'}</small></span>
              <button className="topbar-button" disabled={signingOut} onClick={() => void signOut(logoutToken)}>Sign out</button>
            </div>
          )}
        </div>
      </header>
      {error && <p className="notice error global-notice" role="alert">{error} <button className="text-button" onClick={() => location.reload()}>Reload</button></p>}
      {session === null && !error && <main id="main" className="message" role="status">Opening the workspace…</main>}
      {session !== null && (session.staff
        ? <Workspace staff={session.staff} csrf={session.csrf} />
        : <SignIn session={session} onSignIn={setSession} />)}
    </>
  );
}

const root = document.getElementById('root');
if (!root) throw new Error('The patient workspace is missing its root element.');
createRoot(root).render(<App />);
