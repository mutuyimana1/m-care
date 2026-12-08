import { createContext, useCallback, useContext, useEffect, useMemo, useState, type PropsWithChildren } from 'react';
import { Alert } from 'react-native';

import { useAuth } from '@/contexts/auth-context';
import { api } from '@/services/api';

export type PatientRecord = {
  id: string;
  name: string;
  phone: string;
  motherAccountEmail: string;
  dateOfBirth: string;
  nationalId: string;
  preferredLanguage: string;
  district: string;
  sector: string;
  cell: string;
  village: string;
  facility: string;
  facilityContactPhone: string;
  emergencyContactName: string;
  emergencyContactPhone: string;
  communityHealthWorker: string;
  consent: boolean;
  consentRecordedAt: string;
  confirmationMethod: string;
  pregnancyResult: string;
  confirmationDate: string;
  pregnancyTestDate: string;
  clinicianName: string;
  lastMenstrualPeriod: string;
  estimatedDueDate: string;
  datingMethod: string;
  datingSource: string;
  gestationalAgeWeeks: string;
  gestationalAgeDays: string;
  gravida: string;
  para: string;
  previousPregnancies: string;
  livingChildren: string;
  pregnancyOutcomes: string;
  previousDeliveryMode: string;
  lastBirthDate: string;
  birthSpacing: string;
  currentSymptoms: string;
  complications: string;
  conditions: string;
  surgicalHistory: string;
  familyHistory: string;
  mentalHealthHistory: string;
  medications: string;
  allergies: string;
  systolic: string;
  diastolic: string;
  weightKg: string;
  heightCm: string;
  temperatureC: string;
  pulse: string;
  respiratoryRate: string;
  oxygenSaturation: string;
  fundalHeightCm: string;
  fetalHeartRate: string;
  estimatedBabyWeightGrams: string;
  hemoglobin: string;
  bloodGroup: string;
  rhesusFactor: string;
  hiv: string;
  syphilis: string;
  urineProtein: string;
  urineGlucose: string;
  hepatitisB: string;
  malaria: string;
  sickleCell: string;
  ultrasoundSummary: string;
  investigationSource: string;
  otherTests: string;
  nextAppointmentDate: string;
  riskFactors: string;
  priorityFindings: string;
  missingAssessments: string;
  followUp: string;
  carePlan: string;
  referralFacility: string;
  referralReason: string;
  referralStatus: ReferralStatus;
  referralOutcome: string;
  postpartumStatus: 'pregnant' | 'postpartum';
  deliveryDate: string;
  postpartumFollowUpDate: string;
  careTeamMessage: string;
  lastIvrCallDate: string;
  lastIvrOutcome: string;
  clinicianApproved: boolean;
  reviewedBy: string;
  reviewedAt: string;
  createdAt: string;
};

export type MaternalSymptomReport = {
  id: string;
  patientId: string;
  referenceCode: string;
  symptoms: string[];
  notes: string;
  onset: string;
  severity: 'Mild' | 'Moderate' | 'Severe' | string;
  pattern: 'Constant' | 'Comes and goes' | string;
  worsening: 'Yes' | 'No' | string;
  contactedChw: boolean;
  visitedFacility: boolean;
  temperatureReading: string;
  bloodPressureReading: string;
  voiceRecordingUri?: string;
  voiceTranscript?: string;
  voiceTranscriptAuthorized?: boolean;
  reportedAt: string;
  status: SymptomReportStatus;
  actions: SymptomReportAction[];
  reviewed: boolean;
  reviewedBy?: string;
  reviewedAt?: string;
};

export type SymptomReportStatus = 'new' | 'acknowledged' | 'contacted' | 'referred' | 'closed';

export type SymptomReportAction = {
  status: SymptomReportStatus;
  actor: string;
  note: string;
  occurredAt: string;
};

export type SymptomReportInput = Omit<
  MaternalSymptomReport,
  'id' | 'patientId' | 'reportedAt' | 'status' | 'actions' | 'reviewed' | 'reviewedBy' | 'reviewedAt'
>;

export type FollowUpRequest = {
  id: string;
  patientId: string;
  message: string;
  requestedAt: string;
  responses: FollowUpResponse[];
  reviewed: boolean;
  reviewedBy?: string;
  reviewedAt?: string;
};

export type FollowUpResponse = {
  message: string;
  responder: string;
  respondedAt: string;
};

export type NutritionCheckIn = {
  id: string;
  patientId: string;
  ateToday: 'Yes' | 'No' | 'Not sure';
  ateFruitOrVegetables: 'Yes' | 'No' | 'Not sure';
  nauseaOrEatingDifficulty: 'Yes' | 'No';
  foodAccessDifficulty: 'Yes' | 'No';
  notes: string;
  recordedAt: string;
};

export type ReferralStatus = 'not-started' | 'sent' | 'received' | 'completed';

type ClinicContextValue = {
  patients: PatientRecord[];
  symptomReports: MaternalSymptomReport[];
  followUpRequests: FollowUpRequest[];
  nutritionCheckIns: NutritionCheckIn[];
  addPatient: (patient: Omit<PatientRecord, 'id' | 'createdAt'>) => Promise<PatientRecord>;
  updateSymptomReportStatus: (
    reportId: string,
    status: SymptomReportStatus,
    actor: string,
    note: string,
  ) => Promise<void>;
  respondToFollowUpRequest: (requestId: string, responder: string, response: string) => Promise<void>;
  updatePatient: (patientId: string, updates: Partial<PatientRecord>) => Promise<void>;
};

const ClinicContext = createContext<ClinicContextValue | null>(null);

export function ClinicProvider({ children }: PropsWithChildren) {
  const { user } = useAuth();
  const [patients, setPatients] = useState<PatientRecord[]>([]);
  const [symptomReports, setSymptomReports] = useState<MaternalSymptomReport[]>([]);
  const [followUpRequests, setFollowUpRequests] = useState<FollowUpRequest[]>([]);
  const [nutritionCheckIns, setNutritionCheckIns] = useState<NutritionCheckIn[]>([]);

  const refreshClinicalRecords = useCallback(async () => {
    const records = await api.getClinicalRecords();
    setPatients(records.patients);
    setSymptomReports(records.symptomReports);
    setFollowUpRequests(records.followUpRequests);
    setNutritionCheckIns(records.nutritionCheckIns);
    return records;
  }, []);

  useEffect(() => {
    let active = true;
    const clearRecords = () => {
      setPatients([]);
      setSymptomReports([]);
      setFollowUpRequests([]);
      setNutritionCheckIns([]);
    };
    if (!user || user.role === 'mother') {
      clearRecords();
      return () => { active = false; };
    }
    clearRecords();
    void api.getClinicalRecords()
      .then((records) => {
        if (!active) return;
        setPatients(records.patients);
        setSymptomReports(records.symptomReports);
        setFollowUpRequests(records.followUpRequests);
        setNutritionCheckIns(records.nutritionCheckIns);
      })
      .catch((error: unknown) => {
        if (!active) return;
        clearRecords();
        const message = error instanceof Error ? error.message : 'Please try again.';
        Alert.alert('Could not load clinical records', message, [
          {
            text: 'Retry',
            onPress: () => {
              void refreshClinicalRecords().catch((retryError: unknown) => {
                Alert.alert(
                  'Clinical records are still unavailable',
                  retryError instanceof Error ? retryError.message : 'Please try again later.',
                );
              });
            },
          },
          { text: 'OK' },
        ]);
      });
    return () => { active = false; };
  }, [user, refreshClinicalRecords]);

  const value = useMemo<ClinicContextValue>(
    () => ({
      patients,
      symptomReports,
      followUpRequests,
      nutritionCheckIns,
      addPatient: async (patient) => {
        const created = await api.registerClinicalPatient(patient);
        const records = await refreshClinicalRecords();
        const record = records.patients.find((item) => item.id === String(created.motherId));
        if (!record) throw new Error('The saved profile could not be loaded for this account.');
        return record;
      },
      updateSymptomReportStatus: async (reportId, status, _actor, note) => {
        const report = symptomReports.find((item) => item.id === reportId);
        if (!report) throw new Error('This symptom report is no longer available. Reload the records and try again.');
        await api.updateClinicalData({
          kind: 'report_action', reportId: Number(reportId),
          patientId: Number(report.patientId), status, note,
        });
        await refreshClinicalRecords();
      },
      respondToFollowUpRequest: async (requestId, _responder, response) => {
        const request = followUpRequests.find((item) => item.id === requestId);
        if (!request) throw new Error('This follow-up request is no longer available. Reload the records and try again.');
        if (!response.trim()) throw new Error('Enter a response before sending.');
        await api.updateClinicalData({
          kind: 'message_reply', requestId: Number(requestId),
          patientId: Number(request.patientId), message: response.trim(),
        });
        await refreshClinicalRecords();
      },
      updatePatient: async (patientId, updates) => {
        await api.updateClinicalData({ kind: 'patient_update', patientId: Number(patientId), updates });
        await refreshClinicalRecords();
      },
    }),
    [followUpRequests, nutritionCheckIns, patients, symptomReports, refreshClinicalRecords],
  );

  return <ClinicContext.Provider value={value}>{children}</ClinicContext.Provider>;
}

export function useClinic() {
  const context = useContext(ClinicContext);
  if (!context) throw new Error('useClinic must be used within ClinicProvider');
  return context;
}
