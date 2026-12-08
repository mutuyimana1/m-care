import { Ionicons } from '@expo/vector-icons';
import { useEffect, useState } from 'react';
import { StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import { Card, Page, PageHeader, UI } from '@/components/mcare-ui';
import { api } from '@/services/api';

type Notif = { id: number; type: string; message: string; referenceId: number | null; referenceType: string; isRead: boolean; createdAt: string };

function notifIcon(type: string): React.ComponentProps<typeof Ionicons>['name'] {
  if (type.includes('alert') || type.includes('urgent')) return 'alert-circle';
  if (type.includes('referral')) return 'git-branch-outline';
  if (type.includes('appointment') || type.includes('reminder')) return 'calendar-outline';
  if (type.includes('message')) return 'chatbubble-outline';
  if (type.includes('guidance')) return 'book-outline';
  return 'notifications-outline';
}

function notifColor(type: string) {
  if (type.includes('alert') || type.includes('urgent')) return { bg: '#FFF0F0', icon: '#D32F2F' };
  if (type.includes('referral')) return { bg: UI.lavender, icon: UI.accentDark };
  if (type.includes('guidance')) return { bg: UI.greenLight, icon: UI.green };
  return { bg: UI.lavender, icon: UI.accentDark };
}

export default function MotherNotificationsScreen() {
  const [items, setItems] = useState<Notif[]>([]);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    Promise.all([api.getNotifications(), api.markNotificationsRead()])
      .then(([data]) => setItems(data.notifications))
      .catch((reason: Error) => setError(reason.message))
      .finally(() => setLoading(false));
  }, []);

  return (
    <Page>
      <PageHeader eyebrow="YOUR UPDATES" title="Notifications" subtitle="Messages and updates from your care team." />

      {loading ? (
        <Card><Text style={styles.muted}>Loading your notifications…</Text></Card>
      ) : error ? (
        <Card><Text style={styles.muted}>{error}</Text></Card>
      ) : items.length === 0 ? (
        <Card>
          <View style={styles.empty}>
            <Ionicons name="notifications-off-outline" size={38} color={UI.muted} />
            <Text style={styles.emptyText}>No notifications yet.</Text>
          </View>
        </Card>
      ) : (
        items.map((item) => {
          const colors = notifColor(item.type);
          return (
            <Card key={item.id} style={[styles.card, !item.isRead && styles.unread]}>
              <View style={styles.row}>
                <View style={[styles.iconWrap, { backgroundColor: colors.bg }]}>
                  <Ionicons name={notifIcon(item.type)} size={22} color={colors.icon} />
                </View>
                <View style={styles.copy}>
                  <View style={styles.titleRow}>
                    <Text style={styles.type}>{item.type.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())}</Text>
                    {!item.isRead && <View style={styles.dot} />}
                  </View>
                  <Text style={styles.message}>{item.message}</Text>
                  <Text style={styles.date}>{new Date(item.createdAt).toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</Text>
                </View>
              </View>
            </Card>
          );
        })
      )}
    </Page>
  );
}

const styles = StyleSheet.create({
  card: { padding: 14 },
  unread: { borderColor: UI.accent, borderWidth: 1.5 },
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  iconWrap: { width: 44, height: 44, borderRadius: 14, alignItems: 'center', justifyContent: 'center', flexShrink: 0 },
  copy: { flex: 1, gap: 4 },
  titleRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  type: { color: UI.ink, fontSize: 13, fontWeight: '800', flex: 1 },
  dot: { width: 8, height: 8, borderRadius: 4, backgroundColor: UI.accent },
  message: { color: UI.muted, fontSize: 12, lineHeight: 18 },
  date: { color: UI.muted, fontSize: 10 },
  empty: { alignItems: 'center', gap: 10, paddingVertical: 20 },
  emptyText: { color: UI.muted, fontSize: 13 },
  muted: { color: UI.muted, fontSize: 13 },
});
