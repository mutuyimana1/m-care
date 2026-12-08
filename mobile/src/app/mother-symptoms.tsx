import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Alert, Linking, Pressable, StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import {
  Card,
  Field,
  Page,
  PageHeader,
  PictorialSymptomTile,
  PrimaryButton,
  SectionHeading,
  UI,
} from '@/components/mcare-ui';
import { useLanguage } from '@/contexts/language-context';
import { api, type MotherSymptomsData, type ReportableSymptom, type SymptomReportInput } from '@/services/api';

type Timing = 'Today' | 'Yesterday' | 'More than two days ago';
type Severity = 'mild' | 'moderate' | 'severe';
type Pattern = 'continuous' | 'comes_goes';

function symptomIcon(name: string): React.ComponentProps<typeof Ionicons>['name'] {
  const value = name.toLowerCase();
  if (value.includes('bleed')) return 'water';
  if (value.includes('pain')) return 'flash';
  if (value.includes('fever')) return 'thermometer';
  if (value.includes('movement')) return 'body';
  if (value.includes('headache') || value.includes('vision')) return 'alert-circle';
  if (value.includes('breath') || value.includes('chest')) return 'fitness';
  if (value.includes('convulsion') || value.includes('seizure')) return 'pulse';
  return 'help-circle';
}

function OptionRow<T extends string>({ label, options, value, onChange, labels }: {
  label: string;
  options: readonly T[];
  value: T | null;
  onChange: (v: T) => void;
  labels?: Record<string, string>;
}) {
  return (
    <View style={styles.optionGroup}>
      <Text style={styles.optionLabel}>{label}</Text>
      <View style={styles.optionRow}>
        {options.map((opt) => (
          <Pressable
            key={opt}
            accessibilityRole="button"
            accessibilityState={{ selected: value === opt }}
            onPress={() => onChange(opt)}
            style={[styles.optionPill, value === opt && styles.optionPillSelected]}>
            <Text style={[styles.optionText, value === opt && styles.optionTextSelected]}>
              {labels?.[opt] ?? opt}
            </Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

export default function MotherSymptomsScreen() {
  const { t } = useLanguage();
  const [data, setData] = useState<MotherSymptomsData | null>(null);
  const [loadError, setLoadError] = useState('');
  const [selected, setSelected] = useState<number[]>([]);
  const [onset, setOnset] = useState<Timing>('Today');
  const [severity, setSeverity] = useState<Severity | null>(null);
  const [pattern, setPattern] = useState<Pattern | null>(null);
  const [worsening, setWorsening] = useState<boolean | null>(null);
  const [alreadySoughtCare, setAlreadySoughtCare] = useState<boolean | null>(null);
  const [temperature, setTemperature] = useState('');
  const [systolic, setSystolic] = useState('');
  const [diastolic, setDiastolic] = useState('');
  const [notes, setNotes] = useState('');
  const [submitted, setSubmitted] = useState(false);
  const [referenceId, setReferenceId] = useState('');
  const [guidance, setGuidance] = useState('');
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    api.getMotherSymptoms().then(setData).catch((error: Error) => setLoadError(error.message));
  }, []);

  const symptoms = data?.symptoms ?? [];
  const hasUrgent = selected.some((id) => symptoms.find((s) => s.id === id)?.urgent);

  const toggleSymptom = (symptom: ReportableSymptom) => {
    setSelected((cur) => cur.includes(symptom.id) ? cur.filter((id) => id !== symptom.id) : [...cur, symptom.id]);
    setSubmitted(false);
  };

  const callNumber = async (number: string) => {
    if (!number) { Alert.alert(t('Call unavailable'), t('No health worker phone number is recorded.')); return; }
    try {
      const url = `tel:${number}`;
      if (await Linking.canOpenURL(url)) await Linking.openURL(url);
      else Alert.alert(t('Call unavailable'), t('Please contact your nearest health facility directly.'));
    } catch { Alert.alert(t('Call unavailable'), t('Please contact your nearest health facility directly.')); }
  };

  const submit = async () => {
    if (selected.length === 0 || submitting) return;
    const onsetDate = new Date();
    if (onset === 'Yesterday') onsetDate.setDate(onsetDate.getDate() - 1);
    if (onset === 'More than two days ago') onsetDate.setDate(onsetDate.getDate() - 3);
    onsetDate.setHours(12, 0, 0, 0);
    const payload: SymptomReportInput = {
      symptomIds: selected,
      onsetAt: onsetDate.toISOString(),
      severity: severity ?? null,
      symptomPattern: pattern ?? null,
      worsening: worsening ?? false,
      alreadySoughtCare: alreadySoughtCare ?? false,
      temperature: temperature.trim() !== '' ? parseFloat(temperature) : null,
      systolic: systolic.trim() !== '' ? parseInt(systolic, 10) : null,
      diastolic: diastolic.trim() !== '' ? parseInt(diastolic, 10) : null,
      notes: notes.trim(),
    };
    setSubmitting(true);
    try {
      const result = await api.submitMotherSymptomReport(payload);
      setReferenceId(result.referenceCode);
      setGuidance(result.guidance);
      setSubmitted(true);
    } catch (error) {
      Alert.alert(t('Could not submit report'), error instanceof Error ? error.message : t('Please try again.'));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Page>
      <PageHeader
        eyebrow={t('Quick support')}
        title={t('Report a symptom')}
        subtitle={t('Select what you feel and answer a few questions')}
        onBack={() => router.back()}
        backLabel={t('Back')}
      />

      {hasUrgent ? (
        <View style={styles.dangerCard}>
          <View style={styles.dangerHeader}>
            <View style={styles.dangerIconWrap}><Ionicons name="warning" size={26} color="#D32F2F" /></View>
            <View style={{ flex: 1, gap: 2 }}>
              <Text style={styles.dangerTitle}>{t('Danger Sign Detected')}</Text>
              <Text style={styles.dangerSub}>{t('Call 114 for emergency assistance. Do not wait for an app reply.')}</Text>
            </View>
          </View>
          <View style={styles.dangerActions}>
            <Pressable accessibilityRole="button" onPress={() => callNumber('114')} style={({ pressed }) => [styles.callBtn, pressed && styles.pressed]}>
              <Ionicons name="call" size={19} color={UI.white} />
              <Text style={styles.callBtnText}>{t('Call 114')}</Text>
            </Pressable>
            <Pressable accessibilityRole="button" onPress={() => callNumber(data?.chwPhone || '')} style={({ pressed }) => [styles.chwBtn, pressed && styles.pressed]}>
              <Ionicons name="person" size={19} color="#D32F2F" />
              <Text style={styles.chwBtnText}>{t('Call Health Worker')}</Text>
            </Pressable>
          </View>
        </View>
      ) : null}

      {loadError ? (
        <Card><Text style={styles.muted}>{loadError}</Text></Card>
      ) : !data ? (
        <Card><Text style={styles.muted}>{t('Loading your linked care profile...')}</Text></Card>
      ) : submitted ? (
        <Card style={styles.successCard}>
          <View style={styles.successRow}>
            <Ionicons name="checkmark-circle" size={36} color={UI.green} />
            <View style={{ flex: 1, gap: 4 }}>
              <Text style={styles.successTitle}>{t('Report submitted')}</Text>
              <Text style={styles.successRef}>{referenceId}</Text>
              <Text style={styles.successSub}>{t('Your care team has been notified.')}</Text>
            </View>
          </View>
          {guidance ? <Text style={styles.guidance}>{guidance}</Text> : null}
          <PrimaryButton label={t('Submit another report')} onPress={() => { setSubmitted(false); setSelected([]); setSeverity(null); setPattern(null); setWorsening(null); setAlreadySoughtCare(null); setTemperature(''); setSystolic(''); setDiastolic(''); setNotes(''); }} />
        </Card>
      ) : (
        <>
          {/* Symptom tiles */}
          <Card style={{ gap: 14 }}>
            <View>
              <Text style={styles.sectionTitle}>{t('Select what you feel')}</Text>
              <Text style={styles.muted}>{t('Tap to select any pain or discomfort')}</Text>
            </View>
            <View style={styles.tilesGrid}>
              {symptoms.map((item) => (
                <PictorialSymptomTile
                  key={item.id}
                  icon={symptomIcon(item.name)}
                  label={t(item.name)}
                  selected={selected.includes(item.id)}
                  urgent={item.urgent}
                  onToggle={() => toggleSymptom(item)}
                />
              ))}
            </View>
          </Card>

          {/* Onset */}
          <Card>
            <OptionRow
              label={t('When did this start?')}
              options={['Today', 'Yesterday', 'More than two days ago'] as const}
              value={onset}
              onChange={setOnset}
            />
          </Card>

          {/* Severity + Pattern */}
          <Card style={{ gap: 16 }}>
            <SectionHeading title={t('Describe your symptoms')} />
            <OptionRow
              label={t('How severe is it?')}
              options={['mild', 'moderate', 'severe'] as const}
              value={severity}
              onChange={setSeverity}
              labels={{ mild: t('Mild'), moderate: t('Moderate'), severe: t('Severe') }}
            />
            <OptionRow
              label={t('Is it constant or comes and goes?')}
              options={['continuous', 'comes_goes'] as const}
              value={pattern}
              onChange={setPattern}
              labels={{ continuous: t('Constant'), comes_goes: t('Comes & goes') }}
            />
            <OptionRow
              label={t('Is it getting worse?')}
              options={['yes', 'no'] as const}
              value={worsening === null ? null : worsening ? 'yes' : 'no'}
              onChange={(v) => setWorsening(v === 'yes')}
              labels={{ yes: t('Yes'), no: t('No') }}
            />
            <OptionRow
              label={t('Have you already sought care?')}
              options={['yes', 'no'] as const}
              value={alreadySoughtCare === null ? null : alreadySoughtCare ? 'yes' : 'no'}
              onChange={(v) => setAlreadySoughtCare(v === 'yes')}
              labels={{ yes: t('Yes'), no: t('No') }}
            />
          </Card>

          {/* Optional measurements */}
          <Card style={{ gap: 14 }}>
            <SectionHeading title={t('Optional measurements')} />
            <Text style={styles.muted}>{t('Fill in if you have a thermometer or BP cuff.')}</Text>
            <Field label={t('Temperature (°C)')} value={temperature} onChangeText={setTemperature} placeholder="e.g. 37.5" keyboardType="decimal-pad" />
            <View style={styles.bpRow}>
              <View style={{ flex: 1 }}>
                <Field label={t('Systolic BP')} value={systolic} onChangeText={setSystolic} placeholder="e.g. 120" keyboardType="number-pad" />
              </View>
              <Text style={styles.bpSlash}>/</Text>
              <View style={{ flex: 1 }}>
                <Field label={t('Diastolic BP')} value={diastolic} onChangeText={setDiastolic} placeholder="e.g. 80" keyboardType="number-pad" />
              </View>
            </View>
          </Card>

          {/* Notes */}
          <Card>
            <Field label={t('Additional notes')} value={notes} onChangeText={setNotes} placeholder={t('Describe anything else...')} multiline numberOfLines={3} maxLength={4000} />
          </Card>

          <PrimaryButton
            label={submitting ? t('Submitting...') : t('Submit report')}
            onPress={submit}
            disabled={selected.length === 0 || submitting}
            icon="send"
          />
        </>
      )}
    </Page>
  );
}

const styles = StyleSheet.create({
  dangerCard: { backgroundColor: '#FFF0F0', borderColor: '#FFCDD2', borderWidth: 2, borderRadius: 20, padding: 16, gap: 14 },
  dangerHeader: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  dangerIconWrap: { width: 44, height: 44, borderRadius: 22, backgroundColor: '#FFEBEE', alignItems: 'center', justifyContent: 'center' },
  dangerTitle: { color: '#B71C1C', fontSize: 16, fontWeight: '800' },
  dangerSub: { color: '#C62828', fontSize: 12, lineHeight: 17 },
  dangerActions: { flexDirection: 'row', gap: 10 },
  callBtn: { flex: 1, minHeight: 50, borderRadius: 14, backgroundColor: '#D32F2F', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  callBtnText: { color: UI.white, fontSize: 14, fontWeight: '800' },
  chwBtn: { flex: 1, minHeight: 50, borderRadius: 14, backgroundColor: UI.white, borderWidth: 1.5, borderColor: '#D32F2F', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  chwBtnText: { color: '#D32F2F', fontSize: 13, fontWeight: '700' },
  sectionTitle: { color: UI.ink, fontSize: 16, fontWeight: '700' },
  muted: { color: UI.muted, fontSize: 12, lineHeight: 18 },
  tilesGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, justifyContent: 'space-between' },
  optionGroup: { gap: 8 },
  optionLabel: { color: UI.ink, fontSize: 13, fontWeight: '700' },
  optionRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  optionPill: { minHeight: 38, paddingHorizontal: 14, borderRadius: 12, backgroundColor: '#F3EDF7', alignItems: 'center', justifyContent: 'center' },
  optionPillSelected: { backgroundColor: UI.accentDark },
  optionText: { color: UI.ink, fontSize: 13, fontWeight: '600' },
  optionTextSelected: { color: UI.white, fontWeight: '700' },
  bpRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  bpSlash: { color: UI.muted, fontSize: 22, fontWeight: '300', marginTop: 18 },
  successCard: { backgroundColor: UI.greenLight, borderColor: '#C8E6C9', gap: 14 },
  successRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  successTitle: { color: UI.green, fontSize: 16, fontWeight: '800' },
  successRef: { color: UI.green, fontSize: 13, fontWeight: '700' },
  successSub: { color: UI.green, fontSize: 12 },
  guidance: { color: UI.ink, fontSize: 13, lineHeight: 20, padding: 12, backgroundColor: UI.white, borderRadius: 12 },
  pressed: { opacity: 0.78 },
});
