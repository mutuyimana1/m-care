import { Ionicons } from '@expo/vector-icons';
import { useEffect, useState } from 'react';
import { Image, StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import { api, type MotherFollowupData } from '@/services/api';
import { Card, InfoLine, Page, PageHeader, SectionHeading, StatusPill, UI } from '@/components/mcare-ui';

const MOTHER_IMAGE = require('@/assets/images/mother2.jpg');

function formatActivityDate(value: string) {
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? 'Date not recorded'
    : date.toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

function statusTone(status: string): 'green' | 'amber' {
  const value = status.toLowerCase();
  if (value.includes('complete') || value.includes('resolved') || value.includes('closed')) return 'green';
  if (value.includes('urgent') || value.includes('critical') || value.includes('high')) return 'amber';
  return 'amber';
}

export default function MotherRecordsScreen() {
  const [data, setData] = useState<MotherFollowupData | null>(null);
  const [error, setError] = useState('');
  useEffect(() => {
    api.getMotherFollowup().then(setData).catch((reason: Error) => setError(reason.message));
  }, []);
  const profile = data?.profile;
  const reports = data?.reports ?? [];
  const referrals = data?.referrals ?? [];

  return (
    <Page>
      <PageHeader eyebrow="YOUR HEALTH JOURNEY" title="Maternal records" subtitle="" />

      <Card style={styles.passportCard}>
        <View style={styles.passportHeader}>
          <Image source={MOTHER_IMAGE} style={styles.motherImage} />
          <View style={styles.passportCopy}>
            <Text style={styles.passportEyebrow}>MATERNAL PASSPORT</Text>
            <Text style={styles.motherName}>{profile?.name || 'Mother'}</Text>
            <Text style={styles.muted}>{profile ? `M-CARE ID · ${profile.id}` : 'Linked care record'}</Text>
          </View>
          <StatusPill label={data ? 'From care record' : 'Loading'} tone={data ? 'green' : 'amber'} />
        </View>
        <View style={styles.metrics}>
          <View style={styles.metric}>
            <Ionicons name="water-outline" size={18} color={UI.accentDark} />
            <Text style={styles.metricLabel}>Blood group</Text>
            <Text style={styles.metricValue}>{profile?.bloodGroup || 'Not recorded'}</Text>
          </View>
          <View style={styles.metricDivider} />
          <View style={styles.metric}>
            <Ionicons name="calendar-outline" size={18} color={UI.accentDark} />
            <Text style={styles.metricLabel}>Due date</Text>
            <Text style={styles.metricValue}>{profile?.dueDate || 'Not recorded'}</Text>
          </View>
        </View>
      </Card>

      <SectionHeading title="Referral updates" action={`${referrals.length}`} />
      {referrals.length ? referrals.map((referral) => (
        <Card key={referral.id} style={styles.referralCard}>
          <View style={styles.sectionLine}>
            <View style={styles.iconTile}><Ionicons name="git-branch-outline" size={21} color={UI.accentDark} /></View>
            <View style={styles.sectionCopy}>
              <Text style={styles.cardTitle}>{referral.facility || 'Receiving facility not recorded'}</Text>
              <Text style={styles.copy}>{referral.reason || 'No referral reason recorded.'}</Text>
            </View>
            <StatusPill label={referral.status || 'Pending'} tone={statusTone(referral.status)} />
          </View>
          <InfoLine label="Referral date" value={referral.date || 'Not recorded'} />
          <InfoLine label="Receiving facility receipt" value={referral.arrivalConfirmed ? 'Confirmed' : 'Not confirmed'} />
          <InfoLine label="Referral outcome" value={[referral.outcome, referral.outcomeNotes].filter(Boolean).join(' · ') || 'Not recorded'} />
        </Card>
      )) : (
        <Card><Text style={styles.copy}>{data ? 'No referral is recorded for this maternal profile.' : error || 'Loading your referrals...'}</Text></Card>
      )}

      <SectionHeading title="Care tracker" />
      <Card>
        <TrackerRow icon="time-outline" label="Next appointment" value={profile?.nextAppointmentDate || 'Not recorded'} />
        <TrackerRow icon="flask-outline" label="Tests to follow up" value={profile?.missingAssessments || 'No pending tests recorded'} />
        <TrackerRow icon="heart-outline" label="Care plan" value={profile?.carePlan || 'No clinician plan recorded'} />
      </Card>

      <SectionHeading title="Symptom reports" action={`${reports.length}`} />
      {reports.length ? (
        <Card style={styles.timelineCard}>
          {reports.map((report, index) => (
            <View key={report.id} style={styles.activity}>
              <View style={styles.timeline}>
                <View style={styles.timelineDot}><Ionicons name="document-text" size={12} color={UI.white} /></View>
                {index < reports.length - 1 ? <View style={styles.timelineLine} /> : null}
              </View>
              <View style={styles.activityCopy}>
                <View style={styles.sectionLine}>
                  <Text style={styles.activityTitle}>{report.referenceCode}</Text>
                  <StatusPill label={report.status || 'Submitted'} tone={statusTone(report.status)} />
                </View>
                <Text style={styles.copy}>{report.symptoms.join(', ') || 'Symptoms not available'}</Text>
                {report.severity ? <Text style={styles.result}>Severity: {report.severity}</Text> : null}
                {report.notes ? <Text style={styles.copy}>{report.notes}</Text> : null}
                <Text style={styles.date}>{formatActivityDate(report.reportedAt)}</Text>
              </View>
            </View>
          ))}
        </Card>
      ) : (
        <Card><Text style={styles.copy}>{data ? 'No symptom reports are recorded for this maternal profile yet.' : error || 'Loading your reports...'}</Text></Card>
      )}
      <Text style={styles.note}>Reports and referral updates are loaded from your M-CARE care record.</Text>
    </Page>
  );
}

function TrackerRow({
  icon,
  label,
  value,
}: {
  icon: React.ComponentProps<typeof Ionicons>['name'];
  label: string;
  value: string;
}) {
  return (
    <View style={styles.trackerRow}>
      <View style={styles.trackerIcon}>
        <Ionicons name={icon} size={17} color={UI.accentDark} />
      </View>
      <View style={styles.trackerCopy}>
        <Text style={styles.metricLabel}>{label}</Text>
        <Text style={styles.trackerValue}>{value}</Text>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  passportCard: { backgroundColor: '#F6ECFD', borderColor: '#EBDDFA' },
  passportHeader: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  motherImage: { width: 58, height: 66, borderRadius: 18, backgroundColor: UI.lavender },
  passportCopy: { flex: 1, gap: 3 },
  passportEyebrow: { color: UI.accentDark, fontSize: 9, fontWeight: '800', letterSpacing: 1 },
  motherName: { color: UI.ink, fontSize: 16, fontWeight: '800' },
  muted: { color: UI.muted, fontSize: 11 },
  metrics: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingTop: 13,
    borderTopWidth: 1,
    borderTopColor: 'rgba(143,89,187,0.16)',
  },
  metric: { flex: 1, gap: 4 },
  metricLabel: { color: UI.muted, fontSize: 11 },
  metricValue: { color: UI.ink, fontSize: 13, fontWeight: '800' },
  metricDivider: { width: 1, height: 38, marginHorizontal: 14, backgroundColor: 'rgba(143,89,187,0.18)' },
  referralCard: { backgroundColor: '#F4ECFC', borderColor: '#EBDDFA' },
  sectionLine: { flexDirection: 'row', alignItems: 'center', gap: 11 },
  iconTile: { width: 42, height: 42, borderRadius: 14, backgroundColor: UI.white, alignItems: 'center', justifyContent: 'center' },
  sectionCopy: { flex: 1, gap: 4 },
  cardTitle: { color: UI.ink, fontSize: 14, fontWeight: '800' },
  copy: { color: UI.muted, fontSize: 12, lineHeight: 18 },
  trackerRow: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  trackerIcon: { width: 34, height: 34, borderRadius: 12, backgroundColor: UI.lavender, alignItems: 'center', justifyContent: 'center' },
  trackerCopy: { flex: 1, gap: 3 },
  trackerValue: { color: UI.ink, fontSize: 12, fontWeight: '700', lineHeight: 17 },
  timelineCard: { gap: 0 },
  activity: { flexDirection: 'row', gap: 11 },
  timeline: { width: 20, alignItems: 'center' },
  timelineDot: { width: 20, height: 20, borderRadius: 10, alignItems: 'center', justifyContent: 'center', backgroundColor: UI.accentDark },
  timelineLine: { width: 1, flex: 1, minHeight: 24, backgroundColor: '#E5D9EC' },
  activityCopy: { flex: 1, gap: 3, paddingBottom: 17 },
  activityTitle: { color: UI.ink, fontSize: 13, fontWeight: '800' },
  result: { color: UI.green, fontSize: 11, fontWeight: '700' },
  date: { color: UI.muted, fontSize: 10 },
  note: { color: UI.muted, fontSize: 10, lineHeight: 15 },
});
