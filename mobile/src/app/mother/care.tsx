import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import { Card, EmergencySOSBanner, Field, Page, PageHeader, PrimaryButton, SectionHeading, UI, VisualActionCard } from '@/components/mcare-ui';
import { api, type MotherFollowupData, type MotherMessagesData } from '@/services/api';

export default function MotherCareScreen() {
  const [profile, setProfile] = useState<MotherFollowupData['profile'] | null>(null);
  const [messages, setMessages] = useState<MotherMessagesData | null>(null);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const [sent, setSent] = useState(false);
  const [sending, setSending] = useState(false);
  useEffect(() => {
    Promise.all([api.getMotherFollowup(), api.getMotherMessages()])
      .then(([followup, thread]) => { setProfile(followup.profile); setMessages(thread); })
      .catch((reason: Error) => setError(reason.message));
  }, []);
  const isPostpartum = profile?.pregnancyStatus === 'delivered';

  const sendRequest = async () => {
    if (!message.trim() || sending) return;
    setSending(true);
    try {
      setMessages(await api.sendMotherMessage(message.trim()));
      setMessage('');
      setSent(true);
      setError('');
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : 'Message could not be sent.');
      Alert.alert('Message not sent', reason instanceof Error ? reason.message : 'Please try again.');
    } finally {
      setSending(false);
    }
  };

  return (
    <Page>
      <PageHeader
        eyebrow="YOUR CARE"
        title={isPostpartum ? 'Postpartum care' : 'Care & follow-up'}
        subtitle="Reach urgent help or message your assigned care team."
      />
      <EmergencySOSBanner phoneNumber="114" chwPhone={profile?.chwPhone || undefined} />
      <Card style={styles.appointmentCard}>
        <View style={styles.heading}>
          <View style={styles.icon}><Ionicons name={isPostpartum ? 'heart-outline' : 'calendar-outline'} size={21} color={UI.accentDark} /></View>
          <View style={styles.flex}>
            <Text style={styles.title}>{isPostpartum ? 'Postpartum follow-up' : 'Next appointment'}</Text>
            <Text style={styles.appointmentDate}>{profile?.nextAppointmentDate || 'Not recorded'}</Text>
            {isPostpartum && profile?.deliveryDate ? <Text style={styles.copy}>Delivery: {profile.deliveryDate}</Text> : null}
          </View>
        </View>
      </Card>

      <VisualActionCard icon="medkit" iconBg="#FFEBEE" iconColor="#D32F2F" title="Share a symptom or concern" subtitle="Report pain, fever, or bleeding directly to your care worker" onPress={() => router.push('/mother-symptoms')} />

      <Card>
        <SectionHeading title="Talk to a health professional" />
        <Text style={styles.copy}>Send a message to your assigned care-team member. For emergencies, seek care now instead of waiting for a reply.</Text>
        {messages?.partner ? (
          <>
            <Text style={styles.copy}>Care-team contact: {messages.partner}</Text>
            {messages.messages.map((item) => (
              <View key={item.id} style={item.isMine ? styles.messageBubble : styles.replyBubble}>
                <Text style={styles.messageLabel}>{item.isMine ? 'You' : messages.partner} · {new Date(item.sentAt).toLocaleString()}</Text>
                <Text style={styles.copy}>{item.body}</Text>
              </View>
            ))}
            <Field label="Your question or request" value={message} onChangeText={setMessage} placeholder="Write a short message" multiline numberOfLines={3} maxLength={4000} />
            <PrimaryButton label={sending ? 'Sending…' : 'Send message'} onPress={sendRequest} disabled={!message.trim() || sending} />
            {sent ? <Text style={styles.success}>Your message was sent to your care team.</Text> : null}
          </>
        ) : (
          <Text style={styles.copy}>{error || (messages ? 'No care-team member is assigned to your profile.' : 'Loading your care-team contact…')}</Text>
        )}
      </Card>

      {profile ? (
        <Card style={styles.careTeamCard}>
          <View style={styles.heading}>
            <View style={styles.icon}><Ionicons name="medical-outline" size={21} color={UI.accentDark} /></View>
            <View style={styles.flex}>
              <Text style={styles.title}>{profile.facility || 'Facility not recorded'}</Text>
              <Text style={styles.copy}>Care team: {profile.chwName || 'Not recorded'}</Text>
            </View>
          </View>
        </Card>
      ) : null}
    </Page>
  );
}

const styles = StyleSheet.create({
  emergencyCard: { backgroundColor: '#FFF1F1', borderColor: '#F1D6D8', gap: 14 },
  emergencyHeading: { flexDirection: 'row', alignItems: 'center', gap: 11 },
  emergencyIcon: { width: 42, height: 42, borderRadius: 14, backgroundColor: '#FFFFFF', alignItems: 'center', justifyContent: 'center' },
  heading: { flexDirection: 'row', alignItems: 'center', gap: 11 },
  icon: { width: 42, height: 42, borderRadius: 14, backgroundColor: UI.lavender, alignItems: 'center', justifyContent: 'center' },
  flex: { flex: 1, gap: 4 },
  title: { color: UI.ink, fontSize: 14, lineHeight: 20, fontWeight: '800' },
  copy: { color: UI.muted, fontSize: 12, lineHeight: 18 },
  callButton: { minHeight: 48, borderRadius: 15, backgroundColor: UI.red, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  callButtonText: { color: UI.white, fontSize: 14, fontWeight: '800' },
  pressed: { opacity: 0.78 },
  appointmentCard: { backgroundColor: '#F6ECFD', borderColor: '#EBDDFA' },
  appointmentDate: { color: UI.accentDark, fontSize: 16, fontWeight: '800' },
  success: { color: UI.green, fontSize: 12, fontWeight: '700' },
  conversation: { gap: 8 },
  messageThread: { gap: 7, paddingTop: 8, borderTopWidth: 1, borderTopColor: UI.border },
  messageBubble: { alignSelf: 'flex-start', maxWidth: '94%', padding: 11, gap: 4, borderRadius: 14, backgroundColor: '#F6ECFD' },
  replyBubble: { alignSelf: 'flex-end', maxWidth: '94%', padding: 11, gap: 4, borderRadius: 14, backgroundColor: UI.greenLight },
  messageLabel: { color: UI.muted, fontSize: 10, fontWeight: '700' },
  note: { color: UI.muted, fontSize: 10, lineHeight: 15 },
  referral: { paddingTop: 10, borderTopWidth: 1, borderTopColor: UI.border, gap: 4 },
  referralTitle: { color: UI.accentDark, fontSize: 12, fontWeight: '800' },
  careTeamCard: { backgroundColor: '#F9F5FB' },
});
