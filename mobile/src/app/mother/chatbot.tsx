import { Ionicons } from '@expo/vector-icons';
import { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  TextInput,
  View,
  type ScrollViewInstance,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { LocalizedText as Text } from '@/components/localized-text';
import { UI } from '@/components/mcare-ui';
import { useLanguage } from '@/contexts/language-context';
import { api } from '@/services/api';

type Turn = { role: string; text: string; at: string };

const WELCOME: Turn = {
  role: 'assistant',
  text: 'Hello! I am your M-CARE health assistant. I can answer questions about your pregnancy, nutrition, and care. For emergencies, call 114 immediately.',
  at: new Date().toISOString(),
};

export default function MotherChatbotScreen() {
  const { t } = useLanguage();
  const [history, setHistory] = useState<Turn[]>([WELCOME]);
  const [message, setMessage] = useState('');
  const [sending, setSending] = useState(false);
  const [error, setError] = useState('');
  const scrollRef = useRef<ScrollViewInstance>(null);

  useEffect(() => {
    api.getChatHistory()
      .then(({ history: h }) => {
        if (h.length > 0) setHistory(h);
      })
      .catch(() => {/* use welcome message */});
  }, []);

  const send = async () => {
    const text = message.trim();
    if (!text || sending) return;
    setMessage('');
    setSending(true);
    setError('');
    const userTurn: Turn = { role: 'mother', text, at: new Date().toISOString() };
    setHistory((prev) => [...prev, userTurn]);
    setTimeout(() => scrollRef.current?.scrollToEnd({ animated: true }), 100);
    try {
      const result = await api.sendChat(text);
      setHistory(result.history.length > 0 ? result.history : (prev) => [...prev, { role: 'assistant', text: result.reply, at: new Date().toISOString() }]);
    } catch (err) {
      setError(err instanceof Error ? err.message : t('Could not send message. Please try again.'));
      setHistory((prev) => prev.filter((t) => t !== userTurn));
      setMessage(text);
    } finally {
      setSending(false);
      setTimeout(() => scrollRef.current?.scrollToEnd({ animated: true }), 150);
    }
  };

  return (
    <SafeAreaView style={styles.root} edges={['top']}>
      <View style={styles.header}>
        <View style={styles.headerIcon}>
          <Ionicons name="sparkles" size={20} color={UI.accentDark} />
        </View>
        <View style={styles.headerCopy}>
          <Text style={styles.headerTitle}>{t('M-CARE Assistant')}</Text>
          <Text style={styles.headerSub}>{t('Pregnancy & health guidance')}</Text>
        </View>
      </View>

      <ScrollView
        ref={scrollRef}
        style={styles.scroll}
        contentContainerStyle={styles.messages}
        showsVerticalScrollIndicator={false}
        onContentSizeChange={() => scrollRef.current?.scrollToEnd({ animated: false })}>
        {history.map((turn, index) => {
          const isMe = turn.role === 'mother';
          return (
            <View key={index} style={[styles.bubble, isMe ? styles.bubbleMe : styles.bubbleBot]}>
              {!isMe && (
                <View style={styles.botAvatar}>
                  <Ionicons name="sparkles" size={14} color={UI.accentDark} />
                </View>
              )}
              <View style={[styles.bubbleBody, isMe ? styles.bubbleBodyMe : styles.bubbleBodyBot]}>
                <Text style={[styles.bubbleText, isMe && styles.bubbleTextMe]}>{turn.text}</Text>
                <Text style={[styles.bubbleTime, isMe && styles.bubbleTimeMe]}>
                  {new Date(turn.at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
                </Text>
              </View>
            </View>
          );
        })}
        {sending && (
          <View style={[styles.bubble, styles.bubbleBot]}>
            <View style={styles.botAvatar}>
              <Ionicons name="sparkles" size={14} color={UI.accentDark} />
            </View>
            <View style={[styles.bubbleBody, styles.bubbleBodyBot, styles.typingBubble]}>
              <ActivityIndicator size="small" color={UI.accentDark} />
            </View>
          </View>
        )}
      </ScrollView>

      {error ? (
        <View style={styles.errorBanner}>
          <Ionicons name="alert-circle-outline" size={16} color={UI.red} />
          <Text style={styles.errorText}>{error}</Text>
        </View>
      ) : null}

      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <View style={styles.inputRow}>
          <TextInput
            style={styles.input}
            value={message}
            onChangeText={setMessage}
            placeholder={t('Ask about your pregnancy or health…')}
            placeholderTextColor="#A6A0AA"
            multiline
            maxLength={2000}
            returnKeyType="send"
            onSubmitEditing={send}
          />
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={t('Send message')}
            onPress={send}
            disabled={!message.trim() || sending}
            style={({ pressed }) => [styles.sendBtn, (!message.trim() || sending) && styles.sendBtnDisabled, pressed && styles.pressed]}>
            <Ionicons name="send" size={20} color={UI.white} />
          </Pressable>
        </View>
        <Text style={styles.disclaimer}>
          {t('For emergencies call 114. This assistant does not provide clinical diagnoses.')}
        </Text>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: UI.background },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingHorizontal: 18,
    paddingVertical: 14,
    backgroundColor: UI.white,
    borderBottomWidth: 1,
    borderBottomColor: UI.border,
  },
  headerIcon: {
    width: 40,
    height: 40,
    borderRadius: 20,
    backgroundColor: UI.lavender,
    alignItems: 'center',
    justifyContent: 'center',
  },
  headerCopy: { flex: 1 },
  headerTitle: { color: UI.ink, fontSize: 15, fontWeight: '800' },
  headerSub: { color: UI.muted, fontSize: 11 },
  scroll: { flex: 1 },
  messages: { paddingHorizontal: 16, paddingVertical: 14, gap: 10 },
  bubble: { flexDirection: 'row', alignItems: 'flex-end', gap: 8 },
  bubbleMe: { flexDirection: 'row-reverse' },
  bubbleBot: {},
  botAvatar: {
    width: 28,
    height: 28,
    borderRadius: 14,
    backgroundColor: UI.lavender,
    alignItems: 'center',
    justifyContent: 'center',
    flexShrink: 0,
    marginBottom: 2,
  },
  bubbleBody: {
    maxWidth: '78%',
    padding: 12,
    borderRadius: 18,
    gap: 4,
  },
  bubbleBodyMe: {
    backgroundColor: UI.accent,
    borderBottomRightRadius: 4,
  },
  bubbleBodyBot: {
    backgroundColor: UI.white,
    borderWidth: 1,
    borderColor: UI.border,
    borderBottomLeftRadius: 4,
  },
  typingBubble: { paddingHorizontal: 18, paddingVertical: 14 },
  bubbleText: { color: UI.ink, fontSize: 14, lineHeight: 20 },
  bubbleTextMe: { color: UI.white },
  bubbleTime: { color: UI.muted, fontSize: 10, alignSelf: 'flex-end' },
  bubbleTimeMe: { color: 'rgba(255,255,255,0.7)' },
  errorBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginHorizontal: 16,
    marginBottom: 6,
    padding: 10,
    borderRadius: 12,
    backgroundColor: '#FFF0F0',
    borderWidth: 1,
    borderColor: '#FFCDD2',
  },
  errorText: { flex: 1, color: UI.red, fontSize: 12 },
  inputRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: 10,
    paddingHorizontal: 14,
    paddingTop: 10,
    paddingBottom: 6,
    backgroundColor: UI.white,
    borderTopWidth: 1,
    borderTopColor: UI.border,
  },
  input: {
    flex: 1,
    minHeight: 44,
    maxHeight: 120,
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderWidth: 1,
    borderColor: UI.border,
    borderRadius: 22,
    color: UI.ink,
    fontSize: 14,
    backgroundColor: UI.background,
  },
  sendBtn: {
    width: 44,
    height: 44,
    borderRadius: 22,
    backgroundColor: UI.accent,
    alignItems: 'center',
    justifyContent: 'center',
  },
  sendBtnDisabled: { backgroundColor: '#C7B5D3' },
  pressed: { opacity: 0.8 },
  disclaimer: {
    color: UI.muted,
    fontSize: 10,
    textAlign: 'center',
    paddingHorizontal: 16,
    paddingBottom: 8,
    backgroundColor: UI.white,
  },
});
