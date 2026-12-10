export type Staff = { name: string; role: 'CLINICIAN' | 'REGISTRAR' };
export type Session = { staff: Staff | null; csrf: string; logoutCsrf: string | null };
export type Patient = { id: number; mrn: string; firstName: string; lastName: string; birthDate: string };
export type PatientPage = { items: Patient[]; nextCursor: number | null };
export const eyeFields = ['odAcuity', 'osAcuity', 'odPressure', 'osPressure'] as const;
export type EyeField = (typeof eyeFields)[number];
export type Measurements = Record<EyeField, number | null> & { notes: string };
export type Amendment = { id: number; author: string; createdAt: string; reason: string; measurements: Measurements };
export type Exam = {
  id: number;
  revision: number;
  status: 'draft' | 'signed';
  createdAt: string;
  author: string;
  signedAt: string | null;
  signer: string | null;
  measurements: Measurements;
  amendments: Amendment[];
};
export type Chart = { patient: Patient; exams: Exam[]; nextExam: number | null };

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly fields: Readonly<Record<string, string>> = {},
  ) {
    super(message);
  }
}

async function request(path: string, init?: RequestInit): Promise<Response> {
  const headers = new Headers(init?.headers);
  headers.set('Accept', 'application/json');
  const response = await fetch(`/api${path}`, { ...init, headers });
  if (!response.ok) {
    if (response.headers.get('Content-Type')?.includes('application/json')) {
      const error: { message?: string; fields?: Record<string, string> } = await response.json();
      throw new ApiError(response.status, error.message ?? `Request failed (${response.status}).`, error.fields);
    }
    throw new ApiError(response.status, `Request failed (${response.status}).`);
  }
  return response;
}

async function read<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await request(path, init);
  return response.json();
}

function json(method: string, body: object, csrf?: string): RequestInit {
  const headers = new Headers({ 'Content-Type': 'application/json' });
  if (csrf) headers.set('X-CSRF-Token', csrf);
  return { method, headers, body: JSON.stringify(body) };
}

const examsPath = (patient: number) => `/patients/${patient}/exams`;

export const api = {
  session: () => read<Session>('/session'),
  async login(email: string, password: string, csrf: string) {
    await request('/login', json('POST', { email, password, csrf }));
  },
  logout: (csrf: string) => read<Session>('/logout', { method: 'POST', body: new URLSearchParams({ _csrf_token: csrf }) }),
  patients(query: string, cursor: number | null = null, signal?: AbortSignal) {
    const params = new URLSearchParams({ q: query });
    if (cursor !== null) params.set('after', String(cursor));
    return read<PatientPage>(`/patients?${params}`, signal ? { signal } : undefined);
  },
  chart(patient: number, before: number | null = null, signal?: AbortSignal) {
    return read<Chart>(`/patients/${patient}${before === null ? '' : `?before=${before}`}`, signal ? { signal } : undefined);
  },
  start(patient: number, csrf: string) {
    return read<{ id: number }>(examsPath(patient), json('POST', {}, csrf));
  },
  async save(patient: number, exam: Exam, values: Measurements, csrf: string) {
    await request(`${examsPath(patient)}/${exam.id}`, json('PUT', { ...values, revision: exam.revision }, csrf));
  },
  async sign(patient: number, exam: Exam, csrf: string) {
    await request(`${examsPath(patient)}/${exam.id}/sign`, json('POST', { revision: exam.revision }, csrf));
  },
  async amend(patient: number, exam: Exam, values: Measurements, reason: string, csrf: string) {
    await request(`${examsPath(patient)}/${exam.id}/amendments`, json('POST', { ...values, reason }, csrf));
  },
};

export const errorMessage = (error: unknown) =>
  error instanceof ApiError ? error.message : 'The chart service could not be reached. Try again.';
