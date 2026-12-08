import { Ionicons } from '@expo/vector-icons';
import { useEffect, useState } from 'react';
import { StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import { Card, Page, PageHeader, SectionHeading, UI } from '@/components/mcare-ui';
import { api, type MotherEducationData } from '@/services/api';

function categoryIcon(category: string): React.ComponentProps<typeof Ionicons>['name'] {
  const value = category.toLowerCase();
  if (value.includes('nutrition') || value.includes('food')) return 'nutrition-outline';
  if (value.includes('visit') || value.includes('appointment')) return 'calendar-outline';
  if (value.includes('medicine') || value.includes('supplement')) return 'medkit-outline';
  if (value.includes('urgent') || value.includes('danger')) return 'alert-circle-outline';
  if (value.includes('birth') || value.includes('postpartum')) return 'heart-outline';
  return 'book-outline';
}

export default function MotherGuidanceScreen() {
  const [data, setData] = useState<MotherEducationData | null>(null);
  const [error, setError] = useState('');
  useEffect(() => {
    api.getMotherEducation().then(setData).catch((reason: Error) => setError(reason.message));
  }, []);
  const currentItems = data?.items.filter((item) => item.category.toLowerCase().includes('postpartum')) ?? [];
  const guidanceItems = data?.items.filter((item) => !currentItems.includes(item)) ?? [];

  return (
    <Page>
      <PageHeader eyebrow="YOUR LEARNING SPACE" title="Guidance for you" subtitle="Information approved by your care team." />
      {data ? (
        <View style={styles.languageBanner}>
          <Ionicons name="language-outline" size={19} color={UI.accentDark} />
          <Text style={styles.languageText}>Showing active education content in {data.language}.</Text>
        </View>
      ) : null}
      {error ? <Card><Text style={styles.copy}>{error}</Text></Card> : null}
      {!data && !error ? <Card><Text style={styles.copy}>Loading approved education content…</Text></Card> : null}
      {guidanceItems.map((item) => (
        <Card key={item.id}>
          <View style={styles.heading}>
            <View style={styles.icon}>
              <Ionicons name={categoryIcon(item.category)} size={20} color={UI.accentDark} />
            </View>
            <Text style={styles.title}>{item.title}</Text>
          </View>
          <Text style={styles.copy}>{item.body}</Text>
        </Card>
      ))}
      <SectionHeading title="After delivery" />
      {currentItems.map((item) => (
        <Card key={item.id}><Text style={styles.title}>{item.title}</Text><Text style={styles.copy}>{item.body}</Text></Card>
      ))}
      {data && guidanceItems.length === 0 && currentItems.length === 0 ? <Card><Text style={styles.copy}>No approved education content is available yet.</Text></Card> : null}
      <Text style={styles.disclaimer}>Follow guidance from your local care team for your individual health needs.</Text>
    </Page>
  );
}

const styles = StyleSheet.create({
  languageBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 9,
    padding: 13,
    borderRadius: 14,
    backgroundColor: UI.lavender,
  },
  languageText: { color: UI.accentDark, fontSize: 12, fontWeight: '700', flex: 1 },
  heading: { flexDirection: 'row', alignItems: 'center', gap: 11 },
  icon: {
    width: 40,
    height: 40,
    borderRadius: 13,
    backgroundColor: UI.lavender,
    alignItems: 'center',
    justifyContent: 'center',
  },
  title: { color: UI.ink, fontSize: 15, fontWeight: '800', flex: 1 },
  copy: { color: UI.muted, fontSize: 13, lineHeight: 20 },
  disclaimer: { color: UI.muted, fontSize: 11, lineHeight: 17, paddingHorizontal: 2 },
});
