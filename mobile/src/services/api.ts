import Constants from 'expo-constants';
import { Platform } from 'react-native';

import type { FollowUpRequest, MaternalSymptomReport, NutritionCheckIn, PatientRecord } from '@/contexts/clinic-context';

export type ApiUser = {
  id: number;
  username: string;
  email: string;
  name: string;
  firstName: string;
  lastName: string;
  phone: string;
  role: 'mother' | 'doctor' | 'chw';
  webRoleId: number;
  facilityId: number | null;
  motherId: number | null;
  preferredLanguage: string;
};
export type AuthResponse = { user: ApiUser; token: string };
export type MotherHomePatient = {
  id: number;
  name: string;
  pregnancyResult: string;
  pregnancyStatus: string;
  gestationalAgeWeeks: string;
  gestationalAgeMonths: string;
  postpartumStatus: 'pregnant' | 'postpartum';
  nextAppointmentDate: string;
  facility: string;
  communityHealthWorker: string;
  communityHealthWorkerPhone: string;
  emergencyContactPhone: string;
};
export type MotherHomeResponse = {
  patient: MotherHomePatient;
  portal: {
    openReports: number;
    openReferrals: number;
    unreadUpdates: number;
    reminders: { type: string; message: string; date: string }[];
  };
};
export type NutritionContent = {
  id: number;
  title: string;
  body: string;
  trimester: string;
  type: string;
  language: string;
};
export type NutritionCheckInRecord = {
  id: number;
  recordedAt: string;
  mealsPerDay: number | null;
  ateToday: boolean | null;
  ateFruitOrVegetables: boolean | null;
  nauseaOrEatingDifficulty: boolean | null;
  foodAccessDifficulty: boolean | null;
  notes: string;
};
export type NutritionData = {
  patientId: number;
  preferredLanguage: string;
  pregnancyStatus: string;
  isPostpartum: boolean;
  gestationalAgeWeeks: number | null;
  trimester: 1 | 2 | 3 | null;
  content: NutritionContent[];
  checkins: NutritionCheckInRecord[];
};
export type NutritionCheckInInput = {
  ateToday: 'Yes' | 'No' | 'Not sure';
  ateFruitOrVegetables: 'Yes' | 'No' | 'Not sure';
  nauseaOrEatingDifficulty: 'Yes' | 'No';
  foodAccessDifficulty: 'Yes' | 'No';
  notes: string;
};
export type RoadmapAncVisit = {
  id: number;
  visitDate: string;
  bloodPressure: string;
  hemoglobin: string;
  urineProtein: string;
  fetalHeartRate: string;
  ultrasoundSummary: string;
  otherTests: string;
  notes: string;
  bloodGroup: string;
  weight: string;
};
export type MotherRoadmapData = {
  hasActivePregnancy: boolean;
  pregnancy: null | {
    id: number;
    lmp: string;
    dueDate: string;
    days: number | null;
    weeksElapsed: number | null;
    trimester: 1 | 2 | 3 | null;
    month: number | null;
  };
  ancVisits: RoadmapAncVisit[];
};
export type ReportableSymptom = { id: number; name: string; urgent: boolean };
export type MotherSymptomsData = { symptoms: ReportableSymptom[]; chwPhone: string };
export type SymptomReportInput = {
  symptomIds: number[];
  onsetAt: string | null;
  severity: 'mild' | 'moderate' | 'severe' | null;
  symptomPattern: 'continuous' | 'comes_goes' | null;
  worsening: boolean;
  alreadySoughtCare: boolean;
  temperature: number | null;
  systolic: number | null;
  diastolic: number | null;
  notes: string;
};
export type SymptomReportResult = {
  reportId: number;
  referenceCode: string;
  priority: string;
  guidance: string;
  summary: string;
};
export type ClinicalRecordsData = {
  patients: PatientRecord[];
  symptomReports: MaternalSymptomReport[];
  followUpRequests: FollowUpRequest[];
  nutritionCheckIns: NutritionCheckIn[];
};
export type EducationItem = { id: number; title: string; body: string; category: string; trimester: string; language: string };
export type MotherEducationData = { language: string; items: EducationItem[] };
export type MotherMessagesData = {
  partner: string | null;
  messages: { id: number; isMine: boolean; body: string; sentAt: string }[];
};
export type MotherFollowupData = {
  profile: {
    id: number;
    name: string;
    bloodGroup: string;
    dueDate: string;
    nextAppointmentDate: string;
    missingAssessments: string;
    carePlan: string;
    phone: string;
    consentGiven: boolean;
    preferredLanguage: string;
    facility: string;
    pregnancyStatus: string;
    pregnancyResult: string;
    gestationalAgeWeeks: string;
    gestationalAgeDays: string;
    deliveryDate: string;
    chwName: string;
    chwPhone: string;
  };
  reports: {
    id: number;
    referenceCode: string;
    reportedAt: string;
    status: string;
    symptoms: string[];
    severity: string;
    notes: string;
  }[];
  referrals: {
    id: number;
    date: string;
    facility: string;
    reason: string;
    status: string;
    arrivalConfirmed: boolean;
    outcome: string;
    outcomeNotes: string;
  }[];
};

function resolveLocalhost(url: string): string {
  if (Platform.OS === 'web') return url;
  // Android emulator: localhost/127.0.0.1 → 10.0.2.2
  if (Platform.OS === 'android') {
    return url.replace('localhost', '10.0.2.2').replace('127.0.0.1', '10.0.2.2');
  }
  // iOS simulator: use Expo hostUri if available
  const host = Constants.expoConfig?.hostUri?.split(':')[0];
  if (host) return url.replace('localhost', host).replace('127.0.0.1', host);
  return url;
}

const AUTH_API_URL = resolveLocalhost(
  process.env.EXPO_PUBLIC_AUTH_API_URL || 'http://localhost/care11/mobile_auth_api.php'
);
let accessToken: string | null = null;

export class ApiError extends Error {
  constructor(message: string, readonly status: number) {
    super(message);
    this.name = 'ApiError';
  }
}

export function setAccessToken(token: string | null) {
  accessToken = token;
}

async function request<T>(action: string, options: RequestInit = {}, apiUrl = AUTH_API_URL): Promise<T> {
  let response: Response;
  try {
    response = await fetch(`${apiUrl}?action=${action}`, {
      ...options,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(accessToken ? { Authorization: `Bearer ${accessToken}` } : {}),
        ...options.headers,
      },
    });
  } catch {
    throw new Error(
      `Could not connect to server at ${apiUrl}. Ensure the backend is running and your device is on the same network.`,
    );
  }

  const result = await response.json().catch(() => ({}));
  if (!response.ok) throw new ApiError(result.error || `Request failed (${response.status})`, response.status);
  return result as T;
}

export const api = {
  signIn: (identifier: string, password: string) =>
    request<AuthResponse>('login', { method: 'POST', body: JSON.stringify({ identifier, password }) }, AUTH_API_URL),
  setPreferredLanguage: (language: 'en' | 'rw') =>
    request<{ ok: boolean }>('preferred_language', {
      method: 'POST', body: JSON.stringify({ language }),
    }, AUTH_API_URL),
  signOut: () => request<{ ok: boolean }>('logout', { method: 'POST', body: '{}' }, AUTH_API_URL),
  getCurrentUser: () => request<{ user: ApiUser }>('me', { method: 'GET' }, AUTH_API_URL),
  refreshSession: () => request<{ user: ApiUser; expiresIn: number }>('refresh', { method: 'POST', body: '{}' }, AUTH_API_URL),
  getClinicalRecords: () => request<ClinicalRecordsData>('clinical_records', { method: 'GET' }, AUTH_API_URL),
  registerClinicalPatient: (patient: Omit<PatientRecord, 'id' | 'createdAt'>) =>
    request<{ motherId: number }>('clinical_register', {
      method: 'POST', body: JSON.stringify({ patient }),
    }, AUTH_API_URL),
  updateClinicalData: (data: Record<string, unknown>) =>
    request<{ ok: boolean }>('clinical_update', { method: 'POST', body: JSON.stringify(data) }, AUTH_API_URL),
  getMotherHome: () => request<MotherHomeResponse>('home', { method: 'GET' }, AUTH_API_URL),
  getMotherRoadmap: () => request<MotherRoadmapData>('roadmap', { method: 'GET' }, AUTH_API_URL),
  getMotherSymptoms: () => request<MotherSymptomsData>('symptoms', { method: 'GET' }, AUTH_API_URL),
  submitMotherSymptomReport: (report: SymptomReportInput) =>
    request<SymptomReportResult>('report', { method: 'POST', body: JSON.stringify(report) }, AUTH_API_URL),
  getMotherFollowup: () => request<MotherFollowupData>('followup', { method: 'GET' }, AUTH_API_URL),
  getMotherEducation: () => request<MotherEducationData>('education', { method: 'GET' }, AUTH_API_URL),
  getMotherMessages: () => request<MotherMessagesData>('messages', { method: 'GET' }, AUTH_API_URL),
  sendMotherMessage: (message: string) =>
    request<MotherMessagesData>('messages', { method: 'POST', body: JSON.stringify({ message }) }, AUTH_API_URL),
  getMotherNutrition: () => request<NutritionData>('nutrition', { method: 'GET' }, AUTH_API_URL),
  saveMotherNutritionCheckIn: (checkIn: NutritionCheckInInput) =>
    request<{ ok: boolean }>('nutrition_checkin', {
      method: 'POST', body: JSON.stringify(checkIn),
    }, AUTH_API_URL),
  getNotifications: () =>
    request<{ notifications: { id: number; type: string; message: string; referenceId: number | null; referenceType: string; isRead: boolean; createdAt: string }[] }>('notifications', { method: 'GET' }, AUTH_API_URL),
  markNotificationsRead: () =>
    request<{ ok: boolean }>('mark_notifications_read', { method: 'POST', body: '{}' }, AUTH_API_URL),
  sendChat: (message: string) =>
    request<{ reply: string; history: { role: string; text: string; at: string }[]; conversationId: number }>(
      'chat', { method: 'POST', body: JSON.stringify({ message }) }, AUTH_API_URL,
    ),
  getChatHistory: () =>
    request<{ history: { role: string; text: string; at: string }[]; conversationId: number | null }>(
      'chat_history', { method: 'GET' }, AUTH_API_URL,
    ),
};
