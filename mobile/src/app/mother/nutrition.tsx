import { Ionicons } from '@expo/vector-icons';
import { router } from 'expo-router';
import { Alert, Image, Pressable, StyleSheet, View } from 'react-native';
import { useEffect, useState } from 'react';

import { LocalizedText as Text } from '@/components/localized-text';
import {
  Card,
  Field,
  Page,
  PageHeader,
  PrimaryButton,
  SectionHeading,
  UI,
} from '@/components/mcare-ui';
import {
  api,
  type NutritionCheckInInput,
  type NutritionCheckInRecord,
  type NutritionData,
} from '@/services/api';

type NutritionCheckInDraft = {
  ateToday: NutritionCheckInInput['ateToday'] | '';
  ateFruitOrVegetables: NutritionCheckInInput['ateFruitOrVegetables'] | '';
  nauseaOrEatingDifficulty: NutritionCheckInInput['nauseaOrEatingDifficulty'] | '';
  foodAccessDifficulty: NutritionCheckInInput['foodAccessDifficulty'] | '';
  notes: string;
};

const emptyCheckIn: NutritionCheckInDraft = {
  ateToday: '',
  ateFruitOrVegetables: '',
  nauseaOrEatingDifficulty: '',
  foodAccessDifficulty: '',
  notes: '',
};

export default function MotherNutritionScreen() {
  const [checkIn, setCheckIn] = useState<NutritionCheckInDraft>(emptyCheckIn);
  const [checkInSubmitted, setCheckInSubmitted] = useState(false);
  const [nutritionData, setNutritionData] = useState<NutritionData | null>(null);
  const [latestCheckIn, setLatestCheckIn] = useState<NutritionCheckInRecord | null>(null);
  const [isSavingCheckIn, setIsSavingCheckIn] = useState(false);

  useEffect(() => {
    api.getMotherNutrition()
      .then((data) => {
        setNutritionData(data);
        setLatestCheckIn(data.checkins[0] ?? null);
      })
      .catch((error: unknown) => {
        Alert.alert(
          'Could not load nutrition data',
          error instanceof Error ? error.message : 'Please try again later.',
        );
      });
  }, []);

  const weeks = nutritionData?.gestationalAgeWeeks ?? NaN;
  const trimester = nutritionData?.trimester ?? null;
  const isPostpartum = nutritionData?.isPostpartum ?? false;
  const stageLabel = isPostpartum ? 'Postpartum nutrition' : trimester ? ['First trimester', 'Second trimester', 'Third trimester'][trimester - 1] : 'Pregnancy nutrition';
  const stageRange = isPostpartum ? 'After delivery' : trimester ? ['Weeks 1–12', 'Weeks 13–27', 'Weeks 28–40'][trimester - 1] : '';
  const nutritionContent = nutritionData?.content ?? [];
  const canSubmitCheckIn = Boolean(
    nutritionData &&
      checkIn.ateToday &&
      checkIn.ateFruitOrVegetables &&
      checkIn.nauseaOrEatingDifficulty &&
      checkIn.foodAccessDifficulty &&
      !isSavingCheckIn,
  );

  const saveCheckIn = async () => {
    if (
      !nutritionData ||
      !checkIn.ateToday ||
      !checkIn.ateFruitOrVegetables ||
      !checkIn.nauseaOrEatingDifficulty ||
      !checkIn.foodAccessDifficulty
    ) return;
    setIsSavingCheckIn(true);
    try {
      await api.saveMotherNutritionCheckIn({
        ateToday: checkIn.ateToday,
        ateFruitOrVegetables: checkIn.ateFruitOrVegetables,
        nauseaOrEatingDifficulty: checkIn.nauseaOrEatingDifficulty,
        foodAccessDifficulty: checkIn.foodAccessDifficulty,
        notes: checkIn.notes.trim(),
      });
      const refreshedData = await api.getMotherNutrition();
      setNutritionData(refreshedData);
      setLatestCheckIn(refreshedData.checkins[0] ?? null);
      setCheckIn(emptyCheckIn);
      setCheckInSubmitted(true);
    } catch (error) {
      Alert.alert(
        'Could not save check-in',
        error instanceof Error ? error.message : 'Please try again later.',
      );
    } finally {
      setIsSavingCheckIn(false);
    }
  };

  return (
    <Page>
      <PageHeader
        eyebrow="NOURISH YOURSELF"
        title="Nutrition"
        subtitle="Food ideas tailored to your recorded pregnancy stage."
      />

      <Card style={styles.hero}>
        <Image source={require('@/assets/images/baby2.jpg')} style={styles.heroImage} />
        <View style={styles.heroCopy}>
          <Text style={styles.heroEyebrow}>NUTRITION GUIDANCE</Text>
          <Text style={styles.heroTitle}>{stageLabel}</Text>
          <Text style={styles.heroDetail}>
            {isPostpartum
              ? 'Postpartum'
              : trimester
                ? `${stageRange} · ${weeks} weeks recorded`
                : 'Ask your care team to confirm your current trimester.'}
          </Text>
        </View>
      </Card>

      {!isPostpartum && trimester ? (
        <View style={styles.trimesterTrack}>
          {([1, 2, 3] as const).map((item) => (
            <View key={item} style={[styles.trimesterStep, item === trimester && styles.trimesterStepActive]}>
              <Text style={[styles.trimesterText, item === trimester && styles.trimesterTextActive]}>
                {item === 1 ? '1st' : item === 2 ? '2nd' : '3rd'} trimester
              </Text>
            </View>
          ))}
        </View>
      ) : null}

      <SectionHeading title="Recommended guidance" />
      {nutritionContent.length ? nutritionContent.map((item) => (
        <Card key={item.id} style={styles.foodCard}>
          <View style={styles.foodCopy}>
            <Text style={styles.foodTitle}>{item.title}</Text>
            <Text style={styles.copy}>{item.body}</Text>
          </View>
        </Card>
      )) : (
        <Card>
          <Text style={styles.copy}>No approved nutrition content is available for your recorded stage and language.</Text>
        </Card>
      )}

      <Card style={styles.checkInCard}>
        <SectionHeading title="My nutrition check-in" />
        <Text style={styles.copy}>
          A few quick questions help your authorized care team understand any food or nutrition concerns.
        </Text>
        {nutritionData ? (
          <>
            <CheckInQuestion
              label="Have you eaten today?"
              options={['Yes', 'No', 'Not sure']}
              value={checkIn.ateToday}
              onChange={(value) => setCheckIn((current) => ({ ...current, ateToday: value }))}
            />
            <CheckInQuestion
              label="Have you had fruit or vegetables?"
              options={['Yes', 'No', 'Not sure']}
              value={checkIn.ateFruitOrVegetables}
              onChange={(value) => setCheckIn((current) => ({ ...current, ateFruitOrVegetables: value }))}
            />
            <CheckInQuestion
              label="Any nausea or difficulty eating?"
              options={['Yes', 'No']}
              value={checkIn.nauseaOrEatingDifficulty}
              onChange={(value) => setCheckIn((current) => ({ ...current, nauseaOrEatingDifficulty: value }))}
            />
            <CheckInQuestion
              label="Any difficulty accessing food?"
              options={['Yes', 'No']}
              value={checkIn.foodAccessDifficulty}
              onChange={(value) => setCheckIn((current) => ({ ...current, foodAccessDifficulty: value }))}
            />
            <Field
              label="Anything else about food or eating?"
              value={checkIn.notes}
              onChangeText={(notes) => setCheckIn((current) => ({ ...current, notes }))}
              multiline
              numberOfLines={2}
              maxLength={300}
            />
            <PrimaryButton label="Save nutrition check-in" onPress={saveCheckIn} disabled={!canSubmitCheckIn} />
            {checkInSubmitted ? (
              <Text style={styles.checkInSuccess}>Your check-in was saved for your care team.</Text>
            ) : null}
            {latestCheckIn ? (
              <Text style={styles.checkInMeta}>
                Last check-in: {latestCheckIn.recordedAt}
              </Text>
            ) : null}
          </>
        ) : (
          <Text style={styles.copy}>Nutrition check-in will be available when your profile loads.</Text>
        )}
      </Card>

      {nutritionContent.filter((item) => item.type.toLowerCase() === 'safety').map((item) => (
        <Card key={item.id} style={styles.safetyCard}>
          <View style={styles.focusHeading}>
            <Ionicons name="shield-checkmark-outline" size={20} color={UI.green} />
            <Text style={styles.safetyTitle}>{item.title}</Text>
          </View>
          <Text style={styles.copy}>{item.body}</Text>
        </Card>
      ))}

      <Pressable
        accessibilityRole="button"
        onPress={() => router.push('/mother/guidance')}
        style={({ pressed }) => [styles.guidanceLink, pressed && styles.pressed]}>
        <Text style={styles.guidanceText}>More pregnancy guidance</Text>
        <Ionicons name="arrow-forward" size={17} color={UI.accentDark} />
      </Pressable>
    </Page>
  );
}

function CheckInQuestion<T extends 'Yes' | 'No' | 'Not sure'>({
  label,
  options,
  value,
  onChange,
}: {
  label: string;
  options: readonly T[];
  value: T | '';
  onChange: (value: T) => void;
}) {
  return (
    <View style={styles.checkInQuestion}>
      <Text style={styles.checkInLabel}>{label}</Text>
      <View style={styles.answerRow}>
        {options.map((option) => (
          <Pressable
            key={option}
            accessibilityRole="button"
            accessibilityState={{ selected: value === option }}
            onPress={() => onChange(option)}
            style={[styles.answerOption, value === option && styles.answerOptionSelected]}>
            <Text style={[styles.answerText, value === option && styles.answerTextSelected]}>
              {option}
            </Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  hero: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#F3E8FC', borderColor: '#EBDDFA' },
  heroImage: { width: 68, height: 74, borderRadius: 16 },
  heroCopy: { flex: 1, gap: 4 },
  heroEyebrow: { color: UI.accentDark, fontSize: 9, fontWeight: '800', letterSpacing: 1 },
  heroTitle: { color: UI.ink, fontSize: 17, fontWeight: '800' },
  heroDetail: { color: UI.muted, fontSize: 11 },
  trimesterTrack: { flexDirection: 'row', gap: 7 },
  trimesterStep: { flex: 1, minHeight: 34, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: '#F1EDF4' },
  trimesterStepActive: { backgroundColor: UI.accent },
  trimesterText: { color: UI.muted, fontSize: 10, fontWeight: '700' },
  trimesterTextActive: { color: UI.white },
  focusCard: { backgroundColor: '#F8F3FB' },
  nutritionContentItem: { gap: 4 },
  nutritionContentTitle: { color: UI.ink, fontSize: 12, lineHeight: 16, fontWeight: '800' },
  focusHeading: { flexDirection: 'row', alignItems: 'center', gap: 9 },
  focusIcon: { width: 34, height: 34, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: UI.lavender },
  focusTitle: { color: UI.ink, fontSize: 14, fontWeight: '800' },
  copy: { color: UI.muted, fontSize: 12, lineHeight: 18 },
  foodList: { flexDirection: 'row', flexWrap: 'wrap', gap: 9 },
  foodCard: { width: '48%', gap: 8, padding: 10 },
  foodImage: { width: '100%', height: 96, borderRadius: 12, backgroundColor: UI.lavender },
  foodCopy: { flex: 1, gap: 3 },
  foodTitle: { color: UI.ink, fontSize: 12, lineHeight: 16, fontWeight: '800' },
  safetyCard: { backgroundColor: UI.greenLight, borderColor: '#DDEDE4' },
  checkInCard: { backgroundColor: '#F8F3FB' },
  checkInQuestion: { gap: 7 },
  checkInLabel: { color: UI.ink, fontSize: 12, fontWeight: '700' },
  answerRow: { flexDirection: 'row', gap: 7 },
  answerOption: { minHeight: 34, flex: 1, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 8, borderRadius: 12, backgroundColor: '#F1EDF4' },
  answerOptionSelected: { backgroundColor: UI.accentDark },
  answerText: { color: UI.muted, fontSize: 11, fontWeight: '700' },
  answerTextSelected: { color: UI.white },
  checkInSuccess: { color: UI.green, fontSize: 12, fontWeight: '700' },
  checkInMeta: { color: UI.muted, fontSize: 10 },
  safetyTitle: { color: UI.green, fontSize: 14, fontWeight: '800' },
  disclaimer: { color: UI.muted, fontSize: 10, lineHeight: 15 },
  guidanceLink: { minHeight: 46, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8 },
  guidanceText: { color: UI.accentDark, fontSize: 13, fontWeight: '800' },
  pressed: { opacity: 0.75 },
});
