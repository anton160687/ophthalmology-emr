import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ApiError, api, errorMessage } from './api';
import type { Chart, Exam, EyeField, Measurements, Patient, PatientPage, Staff } from './api';

const date = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeZone: 'UTC' });
const time = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' });
const birthDate = (value: string) => date.format(new Date(`${value}T00:00:00Z`));
const fullName = (patient: Patient) => `${patient.firstName} ${patient.lastName}`;

export function Workspace({ staff, csrf }: { staff: Staff; csrf: string }) {
  const [patientId, setPatientId] = useState<number | null>(null);
  const chartRef = useRef<HTMLElement>(null);

  function openPatient(id: number) {
    setPatientId(id);
    const narrow = matchMedia('(max-width: 700px)').matches;
    chartRef.current?.focus({ preventScroll: !narrow });
  }

  return (
    <div className="workspace">
      <PatientDirectory patientId={patientId} onSelect={openPatient} />
      <main className="chart" id="main" tabIndex={-1} ref={chartRef}>
        {patientId === null
          ? <div className="message"><h1>Patient charts</h1><p>Select a patient from the directory to open their record.</p></div>
          : <PatientChart key={patientId} patientId={patientId} staff={staff} csrf={csrf} />}
      </main>
    </div>
  );
}

function PatientDirectory({ patientId, onSelect }: { patientId: number | null; onSelect: (id: number) => void }) {
  const [input, setInput] = useState('');
  const [search, setSearch] = useState({ query: '' });
  const [page, setPage] = useState<PatientPage | null>(null);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    const request = new AbortController();
    void api.patients(search.query, null, request.signal).then(setPage, (failure: unknown) => {
      if (!request.signal.aborted) setError(errorMessage(failure));
    });
    return () => request.abort();
  }, [search]);

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPage(null);
    setError('');
    setSearch({ query: input.trim() });
  }

  async function more() {
    if (page?.nextCursor == null) return;
    setBusy(true);
    setError('');
    try {
      const next = await api.patients(search.query, page.nextCursor);
      setPage({ items: [...page.items, ...next.items], nextCursor: next.nextCursor });
    } catch (failure) {
      setError(errorMessage(failure));
    } finally {
      setBusy(false);
    }
  }

  return (
    <aside className="directory" aria-label="Patient directory">
      <h2>Patient directory</h2>
      <form className="search" role="search" onSubmit={submit}>
        <label className="sr-only" htmlFor="patient-search">Search by name or record number</label>
        <div className="search-fields">
          <input id="patient-search" type="search" placeholder="Name or MRN" value={input} onChange={(event) => setInput(event.target.value)} maxLength={80} disabled={busy} />
          <button type="submit" className="secondary" disabled={busy}>Search</button>
        </div>
      </form>
      {error && <p className="notice error" role="alert">{error}</p>}
      {page === null && !error && <p className="muted" role="status">Loading patients…</p>}
      {page?.items.length === 0 && <p className="muted">No patients match this search.</p>}
      {page && (
        <ul className="patient-list">
          {page.items.map((patient) => (
            <li key={patient.id}>
              <button type="button" className="patient-link" aria-current={patientId === patient.id ? 'true' : undefined} onClick={() => onSelect(patient.id)}>
                <span>{fullName(patient)}<small>{patient.mrn}</small></span>
                <svg viewBox="0 0 16 16" width="16" height="16" fill="none" aria-hidden="true"><path d="m6 3.5 4.5 4.5L6 12.5" stroke="currentColor" strokeWidth="1.5" /></svg>
              </button>
            </li>
          ))}
        </ul>
      )}
      {page?.nextCursor != null && <button className="secondary" disabled={busy} onClick={() => void more()}>{busy ? 'Loading…' : 'Load more patients'}</button>}
    </aside>
  );
}

function PatientChart({ patientId, staff, csrf }: { patientId: number; staff: Staff; csrf: string }) {
  const [chart, setChart] = useState<Chart | null>(null);
  const [selection, setSelection] = useState<number | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [feedback, setFeedback] = useState('');
  const [refresh, setRefresh] = useState(0);

  useEffect(() => {
    const request = new AbortController();
    void api.chart(patientId, null, request.signal).then(setChart, (failure: unknown) => {
      if (!request.signal.aborted) setError(failure);
    });
    return () => request.abort();
  }, [patientId, refresh]);

  function reload() {
    setChart(null);
    setError(null);
    setRefresh((current) => current + 1);
  }

  async function mutate(action: () => Promise<number | void>, message: string): Promise<boolean> {
    setBusy(true);
    setError(null);
    setFeedback('');
    try {
      const id = await action();
      if (typeof id === 'number') setSelection(id);
      setFeedback(message);
      reload();
      return true;
    } catch (failure) {
      setError(failure);
      return false;
    } finally {
      setBusy(false);
    }
  }

  async function more() {
    if (chart?.nextExam == null) return;
    setBusy(true);
    setError(null);
    try {
      const next = await api.chart(patientId, chart.nextExam);
      setChart({ ...chart, exams: [...chart.exams, ...next.exams], nextExam: next.nextExam });
    } catch (failure) {
      setError(failure);
    } finally {
      setBusy(false);
    }
  }

  const exam = chart?.exams.find((item) => item.id === selection) ?? chart?.exams[0];
  const draft = chart?.exams.find((item) => item.status === 'draft');
  const clinician = staff.role === 'CLINICIAN';

  return (
    <>
      {feedback && <p className="notice success" role="status">{feedback}</p>}
      {error !== null && (
        <div className="notice error" role="alert">
          {errorMessage(error)}
          {(chart === null || (error instanceof ApiError && error.status === 409)) && <button className="text-button" onClick={reload}>Reload chart</button>}
        </div>
      )}
      {chart === null && error === null && <p className="message" role="status">Opening the patient chart…</p>}
      {chart && (
        <>
          <header className="patient-header">
            <div>
              <h1>{fullName(chart.patient)}</h1>
              <dl className="demographics">
                <div><dt>MRN</dt><dd>{chart.patient.mrn}</dd></div>
                <div><dt>Date of birth</dt><dd>{birthDate(chart.patient.birthDate)}</dd></div>
              </dl>
            </div>
            {clinician && (
              <button className="primary" disabled={busy || (draft !== undefined && exam?.id === draft.id)} onClick={() => {
                if (draft) { setSelection(draft.id); setError(null); }
                else void mutate(async () => (await api.start(patientId, csrf)).id, 'Examination draft created.');
              }}>{draft ? 'Open draft' : 'New examination'}</button>
            )}
          </header>
          {!clinician && <section className="panel exam-panel"><h2>Demographics only</h2><p className="muted">Clinical examinations are not available to the registrar role.</p></section>}
          {clinician && (
            <div className="chart-content">
              <section className="panel exam-panel" aria-label="Examination">
                {exam
                  ? <ExamDetail key={`${exam.id}:${exam.revision}`} exam={exam} busy={busy} fields={error instanceof ApiError ? error.fields : {}}
                      save={(values) => mutate(() => api.save(patientId, exam, values, csrf), 'Draft measurements saved.')}
                      sign={() => mutate(() => api.sign(patientId, exam, csrf), 'Examination signed.')}
                      amend={(values, reason) => mutate(() => api.amend(patientId, exam, values, reason, csrf), 'Amendment added. The original examination is unchanged.')} />
                  : <><h2>No examinations yet</h2><p className="muted">Create an examination to record findings for this patient.</p></>}
              </section>
              <aside className="panel history" aria-label="Examination history">
                <h2>Exam history</h2>
                {chart.exams.length === 0 && <p className="muted">Saved examinations will appear here.</p>}
                <ol className="history-list">
                  {chart.exams.map((item) => (
                    <li key={item.id}>
                      <button className="history-item" type="button" disabled={busy} aria-current={exam?.id === item.id ? 'true' : undefined} onClick={() => {
                        setSelection(item.id); setError(null); setFeedback('');
                      }}>
                        <time dateTime={item.createdAt}>{date.format(new Date(item.createdAt))}</time>
                        <span className={`status ${item.status}`}>{item.status === 'draft' ? 'Draft' : 'Signed'}</span>
                        <small>Exam #{item.id}{item.amendments.length > 0 ? ` · ${item.amendments.length} amended` : ''}</small>
                      </button>
                    </li>
                  ))}
                </ol>
                {chart.nextExam !== null && <button className="secondary" disabled={busy} onClick={() => void more()}>Load earlier exams</button>}
              </aside>
            </div>
          )}
        </>
      )}
    </>
  );
}

const eyes = [
  { code: 'OD', label: 'Right eye', acuity: 'odAcuity', pressure: 'odPressure' },
  { code: 'OS', label: 'Left eye', acuity: 'osAcuity', pressure: 'osPressure' },
] as const;

function EyeGrid({ values }: { values: Measurements }) {
  return (
    <div className="eye-grid">
      {eyes.map((eye) => (
        <section className="eye-sheet" key={eye.code}>
          <h3><span>{eye.code}</span> {eye.label}</h3>
          <dl className="readings">
            <div><dt>Visual acuity</dt><dd>{values[eye.acuity] === null ? 'Not recorded' : `20/${values[eye.acuity]}`}</dd></div>
            <div><dt>Intraocular pressure</dt><dd>{values[eye.pressure] === null ? 'Not recorded' : <>{values[eye.pressure]} <small>mmHg</small></>}</dd></div>
          </dl>
        </section>
      ))}
    </div>
  );
}

function ExamDetail({ exam, fields, busy, save, sign, amend }: {
  exam: Exam; fields: Readonly<Record<string, string>>; busy: boolean;
  save: (values: Measurements) => Promise<boolean>; sign: () => Promise<boolean>;
  amend: (values: Measurements, reason: string) => Promise<boolean>;
}) {
  const [editingAmendment, setEditingAmendment] = useState(false);
  const [confirm, setConfirm] = useState(false);
  const last = exam.amendments.at(-1);
  const signed = exam.status === 'signed';
  const amendmentValues = last?.measurements ?? exam.measurements;

  return (
    <>
      <div className="exam-title">
        <div><h2>{signed ? 'Signed examination' : 'Examination draft'}</h2><p className="muted">Exam #{exam.id} · {exam.author} · {time.format(new Date(exam.createdAt))} UTC</p></div>
        {signed && !editingAmendment && <button className="secondary" disabled={busy} onClick={() => setEditingAmendment(true)}>Add amendment</button>}
      </div>
      {!signed && <MeasurementsForm initial={exam.measurements} fields={fields} busy={busy} onSave={save} actions={(dirty, complete) => (
        confirm && !dirty
          ? <div className="confirm">
              <p>Signing locks the original measurements. Later corrections will be recorded separately.</p>
              <button type="button" className="primary" disabled={busy} onClick={() => void sign()}>Confirm signature</button>
              <button type="button" className="secondary" disabled={busy} onClick={() => setConfirm(false)}>Cancel</button>
            </div>
          : <button type="button" className="secondary" disabled={busy || dirty || !complete} onClick={() => setConfirm(true)}>Sign examination</button>
      )} />}
      {signed && (
        <>
          <p className="signature">Signed by {exam.signer} · {exam.signedAt && time.format(new Date(exam.signedAt))} UTC</p>
          <EyeGrid values={exam.measurements} />
          {exam.measurements.notes && <p className="exam-notes">{exam.measurements.notes}</p>}
          {exam.amendments.length > 0 && (
            <section className="amendments">
              <h3>Amendments</h3>
              {[...exam.amendments].reverse().map((entry) => (
                <details key={entry.id} open={entry.id === last?.id}>
                  <summary>{entry.reason}<small>{entry.author} · {time.format(new Date(entry.createdAt))} UTC</small></summary>
                  <EyeGrid values={entry.measurements} />
                  {entry.measurements.notes && <p className="exam-notes">{entry.measurements.notes}</p>}
                </details>
              ))}
            </section>
          )}
          {editingAmendment && (
            <section className="amendments">
              <h3>Record an amendment</h3>
              <p className="muted">The original and all earlier amendments will be preserved.</p>
              <MeasurementsForm initial={amendmentValues} fields={fields} busy={busy} amendment onSave={amend}
                actions={() => <button type="button" className="secondary" disabled={busy} onClick={() => setEditingAmendment(false)}>Cancel</button>} />
            </section>
          )}
        </>
      )}
    </>
  );
}

function MeasurementsForm({ initial, fields, busy, amendment = false, onSave, actions }: {
  initial: Measurements; fields: Readonly<Record<string, string>>; busy: boolean; amendment?: boolean;
  onSave: (values: Measurements, reason: string) => Promise<boolean>;
  actions: (dirty: boolean, complete: boolean) => React.ReactNode;
}) {
  const [values, setValues] = useState(initial);
  const [reason, setReason] = useState('');
  const dirty = Object.keys(values).some((key) => values[key as keyof Measurements] !== initial[key as keyof Measurements]);
  const complete = eyes.every((eye) => initial[eye.acuity] !== null && initial[eye.pressure] !== null);

  function field(key: EyeField, label: string, units: string, min: number, max: number) {
    return (
      <label>
        {label}
        <span className="measurement-input">
          {units === '20/' && <span aria-hidden="true">{units}</span>}
          <input type="number" step={1} min={min} max={max} required value={values[key] ?? ''}
            aria-label={`${label} (${units === '20/' ? 'Snellen 20 over denominator' : units})`}
            aria-invalid={Boolean(fields[key])} aria-describedby={fields[key] ? `${key}-error` : undefined}
            onChange={(event) => setValues({ ...values, [key]: event.target.value === '' ? null : event.target.valueAsNumber })} />
          {units !== '20/' && <span aria-hidden="true">{units}</span>}
        </span>
        {fields[key] && <small id={`${key}-error`} className="field-error">{fields[key]}</small>}
      </label>
    );
  }

  return (
    <form className="measurements-form" onSubmit={(event) => { event.preventDefault(); void onSave(values, reason); }}>
      <div className="eye-grid">
        {eyes.map((eye) => (
          <fieldset className="eye-sheet" key={eye.code} disabled={busy}>
            <legend><span>{eye.code}</span> {eye.label}</legend>
            {field(eye.acuity, 'Visual acuity', '20/', 10, 800)}
            {field(eye.pressure, 'Intraocular pressure', 'mmHg', 1, 100)}
          </fieldset>
        ))}
      </div>
      <label>Examination notes<textarea rows={3} value={values.notes} onChange={(event) => setValues({ ...values, notes: event.target.value })} maxLength={1000} disabled={busy} />
        {fields.notes && <small className="field-error">{fields.notes}</small>}
      </label>
      {amendment && <label>Reason for amendment<textarea rows={2} value={reason} onChange={(event) => setReason(event.target.value)} required maxLength={300} disabled={busy} />
        {fields.reason && <small className="field-error">{fields.reason}</small>}
      </label>}
      <div className="form-actions">
        <button className="primary" disabled={busy || (!dirty && !amendment)}>{amendment ? 'Save amendment' : 'Save draft'}</button>
        {actions(dirty, complete)}
      </div>
    </form>
  );
}
