import { Link } from 'expo-router';
import { SafeAreaView, StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import { LanguageSwitcher } from '@/components/language-switcher';
import { ThemedView } from '@/components/themed-view';
import { Colors, Spacing } from '@/constants/theme';
import { useTheme } from '@/hooks/use-theme';

export default function SignupScreen() {
  const theme = useTheme();

  return (
    <ThemedView style={styles.container}>
      <SafeAreaView style={styles.safeArea}>
        <View style={styles.content}>
          <LanguageSwitcher />
          <Text style={[styles.subtitle, { color: theme.text }]}>Get a mobile account</Text>
          <Text style={{ color: theme.textSecondary }}>
            Mobile sign-in uses your existing M-CARE website account. For an account or help linking
            your maternal profile, please contact your care team or facility administrator.
          </Text>

          <Link href="/(auth)/login" style={styles.link}>
            <Text style={styles.linkText}>Go to sign in</Text>
          </Link>
        </View>
      </SafeAreaView>
    </ThemedView>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
  },
  safeArea: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    padding: Spacing.four,
  },
  content: {
    width: '100%',
    maxWidth: 480,
    gap: Spacing.three,
  },
  link: {
    alignSelf: 'center',
    color: Colors.light.accent,
    padding: Spacing.two,
  },
  subtitle: {
    fontSize: 18,
    fontWeight: '700',
  },
  linkText: {
    color: Colors.light.accent,
  },
});
