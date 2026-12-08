import { Ionicons, MaterialCommunityIcons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import {
  Alert,
  Image,
  Linking,
  Modal,
  Pressable,
  ScrollView,
  StyleSheet,
  View,
  useWindowDimensions,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { LocalizedText as Text } from '@/components/localized-text';
import { UI } from '@/components/mcare-ui';
import { useAuth } from '@/contexts/auth-context';
import { useLanguage } from '@/contexts/language-context';
import { api, type MotherHomePatient, type MotherHomeResponse } from '@/services/api';
const BABY_IMAGE = require('@/assets/images/mother1.jpg');
const MOTHER_IMAGE = require('@/assets/images/mother2.jpg');

const TOTAL_WEEKS = 40;

const GLASS = 'rgba(255,255,255,0.30)';
const GLASS_BORDER = 'rgba(255,255,255,0.48)';

function Glass({ style, children }: { style?: object | object[]; children: React.ReactNode }) {
  return <View style={[styles.glass, style]}>{children}</View>;
}

export default function MotherHomeScreen() {
  const { user, signOut } = useAuth();
  const { language, setLanguage, t } = useLanguage();
  const insets = useSafeAreaInsets();
  const { width: screenWidth } = useWindowDimensions();
  const isSmallScreen = screenWidth < 380;
  const horizontalPadding = screenWidth < 360 ? 14 : screenWidth < 600 ? 18 : 28;
  const heroHeight = Math.min(Math.max(screenWidth * 0.72, 190), 270);
  const babySize = Math.min(screenWidth * 0.66, 270);
  const [unit, setUnit] = useState<'Weeks' | 'Months'>('Weeks');
  const [profileMenuVisible, setProfileMenuVisible] = useState(false);
  const [patient, setPatient] = useState<MotherHomePatient | null>(null);
  const [portal, setPortal] = useState<MotherHomeResponse['portal'] | null>(null);
  const [notLinked, setNotLinked] = useState(false);
  const [fetchError, setFetchError] = useState<string | null>(null);
  const [unreadCount, setUnreadCount] = useState(0);

  useEffect(() => {
    let active = true;
    Promise.all([api.getMotherHome(), api.getNotifications()])
      .then(([response, notifResponse]) => {
        if (!active) return;
        setPatient(response.patient);
        setPortal(response.portal);
        setNotLinked(!!(response as { notLinked?: boolean }).notLinked);
        setUnreadCount(notifResponse.notifications.filter((n) => !n.isRead).length);
      })
      .catch((err: Error) => {
        if (active) setFetchError(err.message || 'Could not load pregnancy data.');
      });
    return () => { active = false; };
  }, []);

  const fullName = patient?.name || user?.name || t('Mother');
  const recordedWeek = Number(patient?.gestationalAgeWeeks);
  const hasActivePregnancy = patient?.pregnancyStatus === 'active';
  const hasGestationalAge = hasActivePregnancy && Number.isFinite(recordedWeek) && patient?.gestationalAgeWeeks !== '';
  const currentWeek = hasGestationalAge ? recordedWeek : 0;
  const recordedMonth = Number(patient?.gestationalAgeMonths);
  const completed = !hasGestationalAge
    ? '—'
    : unit === 'Weeks' ? (currentWeek === 0 ? '<1' : currentWeek) : Number.isFinite(recordedMonth) && recordedMonth > 0 ? recordedMonth : '—';
  const weeksRemaining = Math.max(TOTAL_WEEKS - currentWeek, 0);
  const monthsRemaining = Math.max(10 - (Number.isFinite(recordedMonth) ? recordedMonth : 0), 0);
  const remaining = !hasGestationalAge
    ? '—'
    : unit === 'Weeks' ? weeksRemaining : Number.isFinite(recordedMonth) && recordedMonth > 0 ? monthsRemaining : '—';
  const noun = unit === 'Weeks' ? 'Week' : 'Month';

  const isPostpartum = patient?.postpartumStatus === 'postpartum';
  const chwName = patient?.communityHealthWorker || t('No care worker assigned');
  const chwPhone = patient?.communityHealthWorkerPhone || '';
  const hasAppointment = Boolean(patient?.nextAppointmentDate);
  const nextVisitDate = hasAppointment
    ? patient?.nextAppointmentDate.slice(0, 10) ?? ''
    : t('No clinic visit scheduled');
  const appointmentLabel = t('Next Clinic Visit');
  const facilityName = hasAppointment
    ? patient?.facility || t('Facility not assigned')
    : t('Facility not assigned');

  const makeCall = async (phone: string) => {
    try {
      const url = `tel:${phone}`;
      if (await Linking.canOpenURL(url)) {
        await Linking.openURL(url);
      } else {
        Alert.alert(t('Call unavailable'), t('Please contact your nearest health facility directly.'));
      }
    } catch {
      Alert.alert(t('Call unavailable'), t('Please contact your nearest health facility directly.'));
    }
  };

  return (
    <View style={styles.root}>
      <LinearGradient
        colors={['#EBDDFA', '#F6ECFD', '#E3F4EA']}
        locations={[0, 0.45, 1]}
        style={StyleSheet.absoluteFill}
      />
      <ScrollView
        showsVerticalScrollIndicator={false}
        contentContainerStyle={{
          paddingTop: insets.top + 12,
          paddingHorizontal: horizontalPadding,
          paddingBottom: 130,
          gap: screenWidth < 360 ? 12 : 16,
        }}>
        {/* Not-linked notice */}
        {notLinked && (
          <View style={styles.notLinkedBanner}>
            <Ionicons name="information-circle-outline" size={18} color="#7B5EA7" />
            <Text style={styles.notLinkedText}>
              {t('Your account is not yet linked to a maternal profile. Contact your care team.')}
            </Text>
          </View>
        )}

        {/* Fetch error notice */}
        {fetchError && (
          <View style={[styles.notLinkedBanner, { borderColor: 'rgba(211,47,47,0.3)', backgroundColor: 'rgba(211,47,47,0.08)' }]}>
            <Ionicons name="alert-circle-outline" size={18} color="#D32F2F" />
            <Text style={[styles.notLinkedText, { color: '#B71C1C' }]}>{fetchError}</Text>
          </View>
        )}

        {/* Header */}
        <View style={styles.header}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={t('Profile options')}
            onPress={() => setProfileMenuVisible(true)}
            style={({ pressed }) => pressed && styles.pressed}>
            <Glass style={styles.profile}>
              <View style={styles.avatar}>
                <Image source={MOTHER_IMAGE} style={styles.avatarImage} />
              </View>
              <View>
                <Text style={styles.profileName}>{fullName}!</Text>
              </View>
            </Glass>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={t('Open notifications')}
            onPress={() => router.push('/mother/notifications')}>
            <Glass style={styles.bell}>
              <Ionicons name="notifications-outline" size={22} color={UI.ink} />
              {unreadCount > 0 ? (
                <View style={styles.badge}><Text style={styles.badgeText}>{unreadCount > 9 ? '9+' : unreadCount}</Text></View>
              ) : null}
            </Glass>
          </Pressable>
        </View>

        {/* 1. Pregnancy / Postpartum Milestone Card */}
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Open pregnancy stages"
          onPress={() => router.push('/mother-stages')}
          style={({ pressed }) => [styles.milestoneCard, pressed && styles.pressed]}>
          <View style={styles.milestoneTopRow}>
            <View style={styles.milestoneBadge}>
              <MaterialCommunityIcons name="progress-check" size={14} color={UI.accentDark} />
              <Text style={styles.milestoneBadgeText}>
                {isPostpartum
                  ? t('POSTPARTUM CARE')
                  : hasGestationalAge
                    ? currentWeek === 0
                      ? t('LESS THAN 1 WEEK')
                      : `${t('WEEK')} ${currentWeek} ${t('OF')} ${TOTAL_WEEKS}`
                    : t('PREGNANCY DATA UNAVAILABLE')}
              </Text>
            </View>
            <View style={styles.titleRight}>
            <Pressable
              accessibilityRole="button"
              onPress={() => setUnit(unit === 'Weeks' ? 'Months' : 'Weeks')}>
              <Glass style={styles.unitPill}>
                <Text style={styles.unitText}>{unit}</Text>
                <Ionicons name="chevron-down" size={10} color={UI.ink} />
              </Glass>
            </Pressable>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Open pregnancy stages"
              onPress={() => router.push('/mother-stages')}
              style={styles.accentCircle}>
              <Ionicons name="arrow-up" size={22} color="#fff" style={{ transform: [{ rotate: '45deg' }] }} />
            </Pressable>
          </View>
          </View>

          <Text style={styles.milestoneHeadline}>
            {isPostpartum
              ? t('Postpartum Recovery')
              : !hasGestationalAge
                ? t('Pregnancy details will appear when your care team records them.')
              : currentWeek < 14
                ? t('1st Trimester, Gentle Care')
                : currentWeek < 28
                  ? t('2nd Trimester, Growing Strong')
                  : t('3rd Trimester, Final Preparation')}
          </Text>

          {/* <Text style={styles.milestoneMessage}>
            {isPostpartum
              ? t('Focus on bonding, rest, and postpartum checkups.')
              : t('Your baby is developing well. Tap to see this week’s changes.')}
          </Text> */}

        </Pressable>

        {/* Hero: baby + two glass stat cards */}
        <View style={[styles.hero, { height: heroHeight }]}>
          <View
            style={[
              styles.babyWrap,
              {
                width: babySize,
                height: babySize,
                left: (screenWidth - horizontalPadding * 2 - babySize) / 2,
                top: (heroHeight - babySize) / 2,
              },
            ]}
            pointerEvents="none">
            {BABY_IMAGE ? (
              <Image source={BABY_IMAGE} style={styles.babyImage} resizeMode="cover" />
            ) : (
              <Text style={styles.babyEmoji}>👶🏽</Text>
            )}
          </View>

          <Glass style={[styles.stat, styles.statLeft, isSmallScreen && styles.statCompact]}>
            <View style={styles.statTop}>
              <Text style={styles.statNumber}>{completed}</Text>
              <View style={styles.statIcon}>
                <MaterialCommunityIcons name="stethoscope" size={20} color={UI.ink} />
              </View>
            </View>
            <Text style={styles.statLabel}>Completed{'\n'}{noun}</Text>
          </Glass>

          <Glass style={[styles.stat, styles.statRight, isSmallScreen && styles.statCompact]}>
            <View style={styles.statTop}>
              <Text style={styles.statNumber}>{remaining}</Text>
              <View style={styles.statIcon}>
                <MaterialCommunityIcons name="stethoscope" size={20} color={UI.ink} />
              </View>
            </View>
            <Text style={styles.statLabel}>Remaining{'\n'}{noun}</Text>
          </Glass>
        </View>

        {/* 2. Next Clinic Appointment (Actionable Reminder) */}
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('View clinic appointments')}
          onPress={() => router.push('/mother/reminders')}
          style={({ pressed }) => [styles.appointmentCard, pressed && styles.pressed]}>
          <View style={styles.appointmentIconWrap}>
            <Ionicons name="calendar" size={24} color={UI.accentDark} />
          </View>
          <View style={styles.appointmentContent}>
            <Text style={styles.appointmentLabel}>{appointmentLabel}</Text>
            <Text style={styles.appointmentDate}>{nextVisitDate}</Text>
            <Text style={styles.appointmentFacility}>{facilityName}</Text>
          </View>
          <Ionicons name="chevron-forward" size={20} color={UI.muted} />
        </Pressable>

        {/* 3. Two Primary Action Buttons */}
        <View style={styles.actionRow}>
          {/* Action A: Report Symptoms */}
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={t('Report Symptoms')}
            onPress={() => router.push('/mother-symptoms')}
            style={({ pressed }) => [styles.actionButton, styles.symptomBtn, pressed && styles.pressed]}>
            <View style={[styles.actionIconCircle, { backgroundColor: '#FFEBEE' }]}>
              <MaterialCommunityIcons name="stethoscope" size={24} color="#D32F2F" />
            </View>
            <Text style={styles.actionBtnTitle}>{t('Feel Unwell?')}</Text>
            <Text style={styles.actionBtnSubtitle}>{t('Check symptoms')}</Text>
          </Pressable>

          {/* Action B: Call Health Worker */}
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={t('Call Health Worker')}
            onPress={() => chwPhone
              ? makeCall(chwPhone)
              : Alert.alert(t('Call unavailable'), t('No care worker phone is recorded.'))}
            style={({ pressed }) => [styles.actionButton, styles.chwBtn, pressed && styles.pressed]}>
            <View style={[styles.actionIconCircle, { backgroundColor: UI.greenLight }]}>
              <Ionicons name="call" size={22} color={UI.green} />
            </View>
            <Text style={styles.actionBtnTitle}>{t('Care Worker')}</Text>
            <Text style={styles.actionBtnSubtitle}>{chwName}</Text>
          </Pressable>
        </View>

        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('Open health education')}
          onPress={() => router.push('/mother/guidance')}
          style={({ pressed }) => [styles.educationShortcut, pressed && styles.pressed]}>
          <View style={styles.educationIcon}>
            <Ionicons name="book-outline" size={21} color={UI.accentDark} />
          </View>
          <View style={styles.educationCopy}>
            <Text style={styles.educationTitle}>{t('Health education')}</Text>
            <Text style={styles.educationSubtitle}>{t('Approved pregnancy and postpartum guidance')}</Text>
          </View>
          <Ionicons name="chevron-forward" size={19} color={UI.muted} />
        </Pressable>

        {/* <View style={styles.summaryCards}>
          <View style={[styles.summaryCard, styles.babyWeightCard]}>
            <View style={styles.summaryIcon}>
              <MaterialCommunityIcons name="baby-face-outline" size={21} color={UI.accentDark} />
            </View>
            <Text style={styles.summaryLabel}>Baby weight</Text>
            <Text style={styles.summaryValue}>
              {patient?.estimatedBabyWeightGrams || '—'}
              <Text style={styles.summaryUnit}> g</Text>
            </Text>
            <Text style={styles.summaryNote}>
              {patient?.estimatedBabyWeightGrams ? 'Care-team estimate' : 'Not recorded'}
            </Text>
          </View>
          <View style={[styles.summaryCard, styles.babyBpmCard]}>
            <View style={styles.summaryIcon}>
              <MaterialCommunityIcons name="heart-pulse" size={21} color={UI.accentDark} />
            </View>
            <Text style={styles.summaryLabel}>Baby BPM</Text>
            <Text style={styles.summaryValue}>
              {patient?.fetalHeartRate || '—'}
              <Text style={styles.summaryUnit}> bpm</Text>
            </Text>
            <Text style={styles.summaryNote}>
              {patient?.fetalHeartRate ? 'Care-team reading' : 'Not recorded'}
            </Text>
          </View>
        </View> */}

        {/* Vitals grid */}
        {/* <View style={[styles.vitals, { columnGap: 12, rowGap: 12 }]}>
          <Vital
            icon={<MaterialCommunityIcons name="heart-pulse" size={22} color={UI.ink} />}
            label="Heart Rate"
            value={patient?.pulse || '—'}
            unit="bpm"
          />
          <Vital
            icon={<Ionicons name="add" size={24} color={UI.ink} />}
            label="Oxygen level"
            value={patient?.oxygenSaturation || '—'}
            unit="SpO₂"
          />
          <Vital
            icon={<Ionicons name="water-outline" size={22} color={UI.ink} />}
            label="Blood Status"
            value={patient?.systolic && patient.diastolic ? `${patient.systolic}/${patient.diastolic}` : '—'}
            unit="mmHg"
          />
          <Vital
            icon={<Ionicons name="thermometer-outline" size={22} color={UI.ink} />}
            label="Temperature"
            value={patient?.temperatureC || '—'}
            unit="°C"
          />
        </View> */}




        {/* 4. One-Tap Rwanda Emergency SOS (114) */}
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={t('Call 114 National Ambulance')}
          onPress={() => makeCall('114')}
          style={({ pressed }) => [styles.sosButton, pressed && styles.pressed]}>
          <View style={styles.sosIconWrap}>
            <Ionicons name="alert-circle" size={22} color="#D32F2F" />
          </View>
          <View style={styles.sosTextWrap}>
            <Text style={styles.sosTitle}>{t('Emergency: Call 114')}</Text>
            <Text style={styles.sosSubtitle}>{t('Free Rwanda Ambulance Hotline')}</Text>
          </View>
          <View style={styles.sosCallPill}>
            <Ionicons name="call" size={14} color={UI.white} />
            <Text style={styles.sosCallText}>{t('114')}</Text>
          </View>
        </Pressable>

      </ScrollView>

      <Modal
        visible={profileMenuVisible}
        transparent
        animationType="fade"
        onRequestClose={() => setProfileMenuVisible(false)}>
        <View style={[styles.profileMenuOverlay, { paddingTop: insets.top + 72 }]}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel={t('Close profile menu')}
            onPress={() => setProfileMenuVisible(false)}
            style={StyleSheet.absoluteFill}
          />
          <View style={styles.profileMenuCard}>
            <Text style={styles.profileMenuTitle}>{fullName}</Text>
            <Pressable
              accessibilityRole="button"
              onPress={() => {
                setProfileMenuVisible(false);
                router.push('/mother/profile');
              }}
              style={({ pressed }) => [styles.profileMenuItem, pressed && styles.pressed]}>
              <Ionicons name="person-outline" size={19} color={UI.accentDark} />
              <Text style={styles.profileMenuItemText}>My profile</Text>
              <Ionicons name="chevron-forward" size={17} color={UI.muted} />
            </Pressable>

            <View style={styles.languageSection}>
              <Text style={styles.languageTitle}>Change language</Text>
              {(['en', 'rw'] as const).map((option) => (
                <Pressable
                  key={option}
                  accessibilityRole="button"
                  accessibilityState={{ selected: language === option }}
                  onPress={() => setLanguage(option)}
                  style={[
                    styles.languageOption,
                    language === option && styles.languageOptionSelected,
                  ]}>
                  <Text style={styles.profileMenuItemText}>
                    {option === 'en' ? 'English' : 'Kinyarwanda'}
                  </Text>
                  {language === option ? (
                    <Ionicons name="checkmark-circle" size={18} color={UI.accentDark} />
                  ) : null}
                </Pressable>
              ))}
            </View>

            <Pressable
              accessibilityRole="button"
              onPress={() => {
                setProfileMenuVisible(false);
                signOut();
                router.replace('/(auth)/login');
              }}
              style={({ pressed }) => [styles.profileMenuItem, pressed && styles.pressed]}>
              <Ionicons name="log-out-outline" size={19} color={UI.red} />
              <Text style={[styles.profileMenuItemText, styles.logoutText]}>Log out</Text>
            </Pressable>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: '#EDE3F7' },
  glass: {
    backgroundColor: GLASS,
    borderWidth: 1,
    borderColor: GLASS_BORDER,
    borderRadius: 24,
    shadowColor: '#8B5CC4',
    shadowOpacity: 0.12,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 6 },
    elevation: 3,
  },

  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  profile: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    padding: 6,
    paddingRight: 14,
    borderRadius: 32,
  },
  profileMenuOverlay: {
    flex: 1,
    alignItems: 'flex-start',
    paddingHorizontal: 18,
    backgroundColor: 'rgba(24, 18, 30, 0.24)',
  },
  profileMenuCard: {
    width: '100%',
    maxWidth: 360,
    padding: 14,
    gap: 7,
    borderRadius: 22,
    backgroundColor: '#FFFFFF',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.9)',
    shadowColor: '#24152E',
    shadowOpacity: 0.18,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 8 },
    elevation: 8,
  },
  profileMenuTitle: {
    color: UI.ink,
    fontSize: 15,
    fontWeight: '800',
    paddingHorizontal: 8,
    paddingBottom: 4,
  },
  profileMenuItem: {
    minHeight: 46,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 11,
    paddingHorizontal: 9,
    borderRadius: 13,
  },
  profileMenuItemText: {
    flex: 1,
    color: UI.ink,
    fontSize: 13,
    fontWeight: '700',
  },
  languageSection: {
    paddingTop: 9,
    borderTopWidth: 1,
    borderTopColor: '#EFE8F2',
  },
  languageTitle: {
    color: UI.muted,
    fontSize: 11,
    fontWeight: '800',
    paddingHorizontal: 9,
    paddingBottom: 5,
  },
  languageOption: {
    minHeight: 40,
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 9,
    borderRadius: 12,
  },
  languageOptionSelected: {
    backgroundColor: '#F6ECFD',
  },
  logoutText: {
    color: UI.red,
  },
  avatar: {
    width: 44,
    height: 44,
    borderRadius: 22,
    overflow: 'hidden',
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarImage: { width: '100%', height: '100%' },
  profileName: { color: UI.ink, fontSize: 15, fontWeight: '800' },
  profileDate: { color: UI.muted, fontSize: 11, marginTop: 2 },
  bell: { width: 52, height: 52, borderRadius: 26, alignItems: 'center', justifyContent: 'center' },
  badge: { position: 'absolute', top: 4, right: 4, minWidth: 17, height: 17, borderRadius: 9, backgroundColor: '#D32F2F', alignItems: 'center', justifyContent: 'center', paddingHorizontal: 3 },
  badgeText: { color: '#fff', fontSize: 9, fontWeight: '900' },

  titleRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  title: { color: UI.ink, fontSize: 25, lineHeight: 32, fontWeight: '700', flexShrink: 1 },
  titleRight: { flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 0 },
  unitPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 12,
    paddingVertical: 9,
    borderRadius: 22,
  },
  unitText: { color: UI.ink, fontSize: 13, fontWeight: '600' },
  accentCircle: {
    width: 36,
    height: 36,
    borderRadius: 23,
    backgroundColor: UI.accent,
    alignItems: 'center',
    justifyContent: 'center',
    shadowColor: UI.accent,
    shadowOpacity: 0.4,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 4 },
    elevation: 4,
  },

  hero: { width: '100%', marginTop: -4, overflow: 'visible' },
  babyWrap: {
    position: 'absolute',
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: 999,
    overflow: 'hidden',
  },
  babyImage: { width: '100%', height: '100%', borderRadius: 999 },
  babyEmoji: { fontSize: 150 },
  stat: { position: 'absolute', width: 132, maxWidth: '43%', padding: 12, gap: 7, borderRadius: 20 },
  statCompact: { width: 112, padding: 10 },
  statLeft: { top: 0, left: 0 },
  statRight: { bottom: 24, right: 0 },
  statTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  statNumber: { color: UI.ink, fontSize: 28, fontWeight: '700' },
  statIcon: {
    width: 40,
    height: 40,
    borderRadius: 20,
    backgroundColor: 'rgba(255,255,255,0.30)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  statLabel: { color: UI.ink, fontSize: 13, lineHeight: 18, fontWeight: '500' },
  heroArrow: { position: 'absolute' },

  reminderButton: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    minHeight: 48,
    borderRadius: 16,
    backgroundColor: 'rgba(255,255,255,0.28)',
    borderWidth: 1,
    borderColor: 'rgba(143, 89, 187, 0.22)',
  },
  reminderText: { color: UI.accentDark, fontSize: 13, fontWeight: '800' },
  pressed: { opacity: 0.8 },

  vitals: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between' },
  vital: { flexGrow: 0, padding: 14, gap: 12, borderRadius: 22,backgroundColor: '#fdf6fe',},
  vitalHeader: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  vitalIcon: {
    width: 40,
    height: 40,
    borderRadius: 20,
    backgroundColor: '#c486f8',
    alignItems: 'center',
    justifyContent: 'center',
  },
  vitalLabel: { color: UI.ink, fontSize: 13, fontWeight: '500', flexShrink: 1 },
  vitalValue: { color: UI.ink, fontSize: 25, fontWeight: '700', flexShrink: 1 },
  vitalUnit: { color: UI.muted, fontSize: 13, fontWeight: '500' },

  summaryCards: { flexDirection: 'row', gap: 12, width: '100%' },
  summaryCard: {
    flex: 1,
    minHeight: 126,
    padding: 14,
    gap: 7,
    borderRadius: 22,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.78)',
  },
  babyWeightCard: { backgroundColor: 'rgba(255,255,255,0.68)' },
  babyBpmCard: { backgroundColor: 'rgba(232,244,239,0.78)' },
  summaryIcon: { width: 38, height: 38, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(255,255,255,0.75)' },
  summaryLabel: { color: UI.muted, fontSize: 12, fontWeight: '600' },
  summaryValue: { color: UI.ink, fontSize: 23, fontWeight: '800' },
  summaryUnit: { color: UI.muted, fontSize: 12, fontWeight: '600' },
  summaryNote: { color: UI.muted, fontSize: 10 },
  highlights: { gap: 9, width: '100%' },
  highlightCard: {
    minHeight: 66,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 11,
    padding: 11,
    borderRadius: 18,
    backgroundColor: 'rgba(255,255,255,0.70)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.84)',
  },
  highlightIcon: { width: 40, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  referralIcon: { backgroundColor: '#F1E5FC' },
  recordIcon: { backgroundColor: '#E6F3ED' },
  highlightCopy: { flex: 1, gap: 2 },
  highlightTitle: { color: UI.ink, fontSize: 13, fontWeight: '800' },
  highlightDetail: { color: UI.accentDark, fontSize: 12, fontWeight: '600' },
  highlightMeta: { color: UI.muted, fontSize: 10 },
  profilePill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: 'rgba(255,255,255,0.72)',
    paddingHorizontal: 10,
    paddingVertical: 6,
    borderRadius: 30,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.9)',
  },

  /* Milestone Card */
  milestoneCard: {
    borderRadius: 24,
    padding: 10,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.95)',
    shadowOpacity: 0.1,
    shadowRadius: 14,
    gap: 8,
  },
  milestoneTopRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  milestoneBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    backgroundColor: UI.lavender,
    paddingHorizontal: 10,
    paddingVertical: 4,
    borderRadius: 20,
  },
  milestoneBadgeText: {
    fontSize: 11,
    fontWeight: '800',
    color: UI.accentDark,
    letterSpacing: 0.5,
  },
  stageArrow: { width: 24, height: 24, alignItems: 'center', justifyContent: 'center' },
  milestoneHeadline: { fontSize: 20, fontWeight: '800', color: UI.ink },
  milestoneMessage: { fontSize: 13, color: UI.muted, lineHeight: 18 },
  progressContainer: { marginTop: 6, gap: 5 },
  progressBarTrack: {
    height: 8,
    borderRadius: 4,
    backgroundColor: '#EAE1F5',
    overflow: 'hidden',
  },
  progressBarFill: {
    height: '100%',
    backgroundColor: UI.accentDark,
    borderRadius: 4,
  },
  progressLabelRow: { flexDirection: 'row', justifyContent: 'space-between' },
  progressLabel: { fontSize: 11, color: UI.muted, fontWeight: '600' },

  /* Next Appointment Card */
  appointmentCard: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: UI.white,
    borderRadius: 20,
    padding: 14,
    gap: 12,
    borderWidth: 1,
    borderColor: UI.border,
    shadowColor: '#2B1238',
    shadowOpacity: 0.04,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 3 },
    elevation: 1,
  },
  appointmentIconWrap: {
    width: 46,
    height: 46,
    borderRadius: 14,
    backgroundColor: UI.lavender,
    alignItems: 'center',
    justifyContent: 'center',
  },
  appointmentContent: { flex: 1, gap: 2 },
  appointmentLabel: { fontSize: 12, fontWeight: '700', color: UI.accentDark, textTransform: 'uppercase' },
  appointmentDate: { fontSize: 15, fontWeight: '800', color: UI.ink },
  appointmentFacility: { fontSize: 12, color: UI.muted },

  /* Two Primary Action Buttons */
  actionRow: { flexDirection: 'row', gap: 12 },
  actionButton: {
    flex: 1,
    minHeight: 100,
    borderRadius: 20,
    padding: 14,
    justifyContent: 'space-between',
    backgroundColor: UI.white,
    borderWidth: 1.5,
    shadowColor: '#2B1238',
    shadowOpacity: 0.05,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 3 },
    elevation: 2,
  },
  symptomBtn: { borderColor: '#FFCDD2' },
  chwBtn: { borderColor: '#C8E6C9' },
  actionIconCircle: {
    width: 40,
    height: 40,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  actionBtnTitle: { fontSize: 15, fontWeight: '800', color: UI.ink, marginTop: 4 },
  actionBtnSubtitle: { fontSize: 11, color: UI.muted },
  educationShortcut: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    minHeight: 68,
    paddingHorizontal: 14,
    borderRadius: 18,
    backgroundColor: UI.white,
    borderWidth: 1,
    borderColor: UI.border,
  },
  educationIcon: {
    width: 40,
    height: 40,
    borderRadius: 13,
    backgroundColor: UI.lavender,
    alignItems: 'center',
    justifyContent: 'center',
  },
  educationCopy: { flex: 1, gap: 3 },
  educationTitle: { color: UI.ink, fontSize: 13, fontWeight: '800' },
  educationSubtitle: { color: UI.muted, fontSize: 11 },

  /* Emergency SOS Button */
  sosButton: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#FFF0F0',
    borderRadius: 18,
    paddingVertical: 10,
    paddingHorizontal: 14,
    borderWidth: 1.5,
    borderColor: '#FFCDD2',
    gap: 10,
  },
  sosIconWrap: { width: 28, height: 28, alignItems: 'center', justifyContent: 'center' },
  sosTextWrap: { flex: 1, gap: 1 },
  sosTitle: { fontSize: 14, fontWeight: '800', color: '#B71C1C' },
  sosSubtitle: { fontSize: 11, color: '#C62828' },
  sosCallPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    backgroundColor: '#D32F2F',
    paddingHorizontal: 10,
    paddingVertical: 6,
    borderRadius: 12,
  },
  sosCallText: { color: UI.white, fontSize: 12, fontWeight: '800' },
  notLinkedBanner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: 'rgba(139,92,196,0.10)',
    borderRadius: 14,
    padding: 12,
    borderWidth: 1,
    borderColor: 'rgba(139,92,196,0.22)',
  },
  notLinkedText: { flex: 1, fontSize: 12, color: '#5B3E8A', fontWeight: '600', lineHeight: 17 },
  modalHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingBottom: 4,
    borderBottomWidth: 1,
    borderBottomColor: UI.border,
  },
  languageOptionText: { fontSize: 13, color: UI.muted, fontWeight: '600' },
  languageOptionTextSelected: { color: UI.accentDark, fontWeight: '800' },
  logoutItem: { backgroundColor: '#FFF5F5', marginTop: 4 },

});
