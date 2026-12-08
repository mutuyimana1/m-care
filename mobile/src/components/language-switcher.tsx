import { Pressable, StyleSheet, View } from 'react-native';

import { LocalizedText as Text } from '@/components/localized-text';
import { useLanguage } from '@/contexts/language-context';

export function LanguageSwitcher() {
  const { language, setLanguage, t } = useLanguage();

  return (
    <View accessibilityLabel={t('Select language')} style={styles.container}>
      {(['en', 'rw'] as const).map((option) => {
        const selected = language === option;
        return (
          <Pressable
            key={option}
            accessibilityRole="button"
            accessibilityState={{ selected }}
            onPress={() => setLanguage(option)}
            style={[styles.option, selected && styles.optionSelected]}>
            <Text style={[styles.label, selected && styles.labelSelected]}>
              {option === 'en' ? 'English' : 'Kinyarwanda'}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    alignSelf: 'flex-end',
    flexDirection: 'row',
    gap: 6,
    marginHorizontal: 18,
    marginTop: 8,
    padding: 4,
    borderRadius: 14,
    backgroundColor: '#FFFFFFCC',
  },
  option: {
    minHeight: 36,
    justifyContent: 'center',
    paddingHorizontal: 10,
    borderRadius: 10,
  },
  optionSelected: {
    backgroundColor: '#F2E6FC',
  },
  label: {
    color: '#77717C',
    fontSize: 11,
    fontWeight: '600',
  },
  labelSelected: {
    color: '#8F59BB',
    fontWeight: '800',
  },
});
