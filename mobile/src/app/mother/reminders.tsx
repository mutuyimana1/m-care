import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import { Card, EmergencySOSBanner, InfoLine, Page, PageHeader, SectionHeading, UI } from '@/components/mcare-ui';
import { api, type MotherFollowupData, type MotherHomeResponse } from '@/services/api';

export default function MotherRemindersScreen() {
  const [home, setHome] = useState<MotherHomeResponse | null>(null);
  const [followup, setFollowup] = useState<MotherFollowupData | null>(null);
  const [error, setError] = useState('');
  useEffect(() => {
    Promise.all([api.getMotherHome(), api.getMotherFollowup()])
      .then(([homeData, followupData]) => { setHome(homeData); setFollowup(followupData); })
      .catch((reason: Error) => setError(reason.message));
  }, []);
  const patient = followup?.profile;
  const tests = patient?.missingAssessments
    ? patient.missingAssessments.split(/[,;]+/).map((item) => item.trim()).filter(Boolean)
    : [];
  const reminders = home?.portal.reminders ?? [];

  return (
    <Page>
      <PageHeader eyebrow="FOLLOW-UP" title="Reminders & next steps" subtitle="Appointments and reminders recorded by your care team." onBack={() => router.replace('/mother')} backLabel="Back" />
      <Card style={styles.cardTone}>
        <View style={styles.headerLine}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, flex: 1 }}>
            <View style={styles.calIcon}><Ionicons name="calendar" size={24} color={UI.accentDark} /></View>
            <View style={{ flex: 1 }}>
              <Text style={styles.title}>{patient?.pregnancyStatus === 'delivered' ? 'Next postpartum follow-up' : 'Next appointment'}</Text>
              <Text style={styles.facilitySubtitle}>{patient?.facility || 'Facility not recorded'}</Text>
            </View>
          </View>
        </View>
        <Text style={styles.strongValue}>{patient?.nextAppointmentDate || home?.patient.nextAppointmentDate || 'Not recorded'}</Text>
      </Card>

      <SectionHeading title="Upcoming reminders" />
      {reminders.length ? reminders.map((item, index) => (
        <Card key={index} style={styles.cardTone}>
          <View style={styles.headerLine}>
            <View style={styles.vitaminIcon}><Ionicons name="notifications-outline" size={21} color={UI.accentDark} /></View>
            <View style={{ flex: 1 }}>
              <Text style={styles.vitaminName}>{item.type.replaceAll('_', ' ')}</Text>
              <Text style={styles.vitaminNote}>{item.date}</Text>
            </View>
          </View>
          <Text style={styles.vitaminNote}>{item.message}</Text>
        </Card>
      )) : <Card><Text style={styles.vitaminNote}>{error || (home ? 'No upcoming reminders are recorded.' : 'Loading your reminders…')}</Text></Card>}

      <SectionHeading title="Care plan" />
      <Card>
        <InfoLine label="Appointment" value={patient?.nextAppointmentDate || 'Not recorded'} />
        <InfoLine label="Facility" value={patient?.facility || 'Not recorded'} />
        <InfoLine label="Health worker" value={patient?.chwName || 'Not recorded'} />
        <InfoLine label="Care plan" value={patient?.carePlan || 'No clinician plan recorded'} />
      </Card>
      {tests.length ? (
        <>
          <SectionHeading title="Tests and checks" />
          <Card>{tests.map((item) => <View key={item} style={styles.checkRow}><Ionicons name="time-outline" size={19} color={UI.amber} /><Text style={styles.checkText}>{item}</Text></View>)}</Card>
        </>
      ) : null}
      <EmergencySOSBanner phoneNumber="114" chwPhone={patient?.chwPhone || undefined} />
    </Page>
  );
}

const styles = StyleSheet.create({
  cardTone: { backgroundColor: '#F3E8FC', borderColor: '#E7D5FB', padding: 18, gap: 10 },
  headerLine: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  calIcon: { width: 44, height: 44, borderRadius: 14, backgroundColor: UI.white, alignItems: 'center', justifyContent: 'center' },
  title: { color: UI.ink, fontSize: 16, fontWeight: '700' },
  facilitySubtitle: { color: UI.muted, fontSize: 12, marginTop: 2 },
  strongValue: { color: UI.accentDark, fontSize: 19, fontWeight: '800' },
  vitaminsRow: { flexDirection: 'row', gap: 12 },
  vitaminCard: {
    flex: 1,
    padding: 14,
    borderRadius: 18,
    backgroundColor: UI.white,
    borderWidth: 1,
    borderColor: UI.border,
    alignItems: 'center',
    gap: 4,
  },
  vitaminIcon: { width: 42, height: 42, borderRadius: 21, alignItems: 'center', justifyContent: 'center', marginBottom: 4 },
  vitaminTime: { color: UI.ink, fontSize: 13, fontWeight: '800' },
  vitaminName: { color: UI.ink, fontSize: 13, fontWeight: '600', textAlign: 'center' },
  vitaminNote: { color: UI.muted, fontSize: 11, textAlign: 'center' },
  checkRow: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 8 },
  checkText: { flex: 1, color: UI.ink, fontSize: 13, lineHeight: 19 },
});
