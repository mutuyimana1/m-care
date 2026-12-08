import { NativeTabs } from 'expo-router/native-tabs';

import { UI } from '@/components/mcare-ui';
import { useLanguage } from '@/contexts/language-context';

export default function MotherTabsLayout() {
  const { t } = useLanguage();

  return (
    <NativeTabs
      backgroundColor={UI.white}
      indicatorColor={UI.lavender}
      labelVisibilityMode="labeled"
      labelStyle={{
        default: { color: UI.muted },
        selected: { color: UI.accentDark },
      }}>
      <NativeTabs.Trigger name="index">
        <NativeTabs.Trigger.Label>{t('Home')}</NativeTabs.Trigger.Label>
        <NativeTabs.Trigger.Icon
          sf={{ default: 'house', selected: 'house.fill' }}
          md="home"
        />
      </NativeTabs.Trigger>
      <NativeTabs.Trigger name="nutrition">
        <NativeTabs.Trigger.Label>{t('Nutrition')}</NativeTabs.Trigger.Label>
        <NativeTabs.Trigger.Icon
          sf={{ default: 'leaf', selected: 'leaf.fill' }}
          md="nutrition"
        />
      </NativeTabs.Trigger>
      <NativeTabs.Trigger name="care">
        <NativeTabs.Trigger.Label>{t('Care')}</NativeTabs.Trigger.Label>
        <NativeTabs.Trigger.Icon
          sf={{ default: 'cross.case', selected: 'cross.case.fill' }}
          md="medical_services"
        />
      </NativeTabs.Trigger>
      <NativeTabs.Trigger name="chatbot">
        <NativeTabs.Trigger.Label>{t('Assistant')}</NativeTabs.Trigger.Label>
        <NativeTabs.Trigger.Icon
          sf={{ default: 'sparkles', selected: 'sparkles' }}
          md="auto_awesome"
        />
      </NativeTabs.Trigger>
      <NativeTabs.Trigger name="records">
        <NativeTabs.Trigger.Label>{t('Records')}</NativeTabs.Trigger.Label>
        <NativeTabs.Trigger.Icon
          sf={{ default: 'doc.text', selected: 'doc.text.fill' }}
          md="description"
        />
      </NativeTabs.Trigger>
    </NativeTabs>
  );
}
