import { Ionicons } from '@expo/vector-icons';
import { StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import { Card, InfoLine, Page, PageHeader, SectionHeading, StatusPill, UI } from '@/components/mcare-ui';
import { useEffect, useState } from 'react';
import { api, type MotherFollowupData } from '@/services/api';
import { useAuth } from '@/contexts/auth-context';

export default function MotherProfileScreen() {
  const { user } = useAuth();
  const [data, setData] = useState<MotherFollowupData | null>(null);
  const [error, setError] = useState('');
  useEffect(() => {
    api.getMotherFollowup().then(setData).catch((reason: Error) => setError(reason.message));
  }, []);
  const patient = data?.profile;
  const isPostpartum = patient?.pregnancyStatus === 'delivered';

  return (
    <Page>
      <PageHeader eyebrow="YOUR M-CARE PROFILE" title="My profile" />

      {/* Identity card */}
      <Card style={styles.profileCard}>
        <View style={styles.profileHeading}>
          <View style={styles.avatar}>
            <Ionicons name="person-outline" size={28} color={UI.accentDark} />
          </View>
          <View style={styles.profileCopy}>
            <Text style={styles.name}>{patient?.name || user?.name || 'Mother'}</Text>
            <Text style={styles.muted}>M-CARE ID · {patient?.id ?? '—'}</Text>
          </View>
          <StatusPill label={data ? (isPostpartum ? 'Postpartum' : 'Pregnant') : 'Loading'} tone={data ? 'green' : 'amber'} />
        </View>
      </Card>

      {patient ? (
        <>
          {/* Pregnancy */}
          <SectionHeading title={isPostpartum ? 'Postpartum' : 'Pregnancy'} />
          <Card>
            <InfoLine label="Status" value={isPostpartum ? 'Postpartum follow-up' : 'Active pregnancy'} />
            <InfoLine label="Gestational age" value={patient.gestationalAgeWeeks ? `${patient.gestationalAgeWeeks} weeks ${patient.gestationalAgeDays || '0'} days` : 'Not recorded'} />
            <InfoLine label="Estimated due date" value={patient.dueDate || 'Not recorded'} />
            {isPostpartum ? <InfoLine label="Delivery date" value={patient.deliveryDate || 'Not recorded'} /> : null}
            <InfoLine label="Blood group" value={patient.bloodGroup || 'Not recorded'} />
          </Card>

          {/* Care team */}
          <SectionHeading title="Care team" />
          <Card>
            <InfoLine label="Facility" value={patient.facility || 'Not recorded'} />
            <InfoLine label="Community health worker" value={patient.chwName || 'Not recorded'} />
            {patient.chwPhone ? <InfoLine label="CHW phone" value={patient.chwPhone} /> : null}
          </Card>

          {/* Personal details */}
          <SectionHeading title="Personal details" />
          <Card>
            <InfoLine label="Phone" value={patient.phone || 'Not recorded'} />
            <InfoLine label="Preferred language" value={patient.preferredLanguage === 'rw' ? 'Kinyarwanda' : 'English'} />
            <InfoLine label="Consent to care record" value={patient.consentGiven ? 'Granted' : 'Not recorded'} />
          </Card>

          {/* Care plan */}
          {(patient.carePlan || patient.missingAssessments) ? (
            <>
              <SectionHeading title="Care plan" />
              <Card>
                {patient.carePlan ? <InfoLine label="Plan" value={patient.carePlan} /> : null}
                {patient.missingAssessments ? <InfoLine label="Pending tests" value={patient.missingAssessments} /> : null}
                <InfoLine label="Next appointment" value={patient.nextAppointmentDate || 'Not recorded'} />
              </Card>
            </>
          ) : null}
        </>
      ) : (
        <Card>
          <Text style={styles.muted}>{error || 'No maternal profile is linked to this account.'}</Text>
        </Card>
      )}

      <Text style={styles.footer}>
        Your profile is managed by your M-CARE care team. Contact them to update your details.
      </Text>
    </Page>
  );
}

const styles = StyleSheet.create({
  profileCard: { backgroundColor: '#F6ECFD', borderColor: '#EBDDFA' },
  profileHeading: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  avatar: { width: 56, height: 56, borderRadius: 20, backgroundColor: UI.white, alignItems: 'center', justifyContent: 'center' },
  profileCopy: { flex: 1, gap: 3 },
  name: { color: UI.ink, fontSize: 17, fontWeight: '800' },
  muted: { color: UI.muted, fontSize: 12 },
  footer: { color: UI.muted, fontSize: 11, lineHeight: 17 },
});
