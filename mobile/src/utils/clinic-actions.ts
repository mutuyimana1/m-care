import { Alert } from 'react-native';

export async function runClinicAction(action: () => Promise<unknown>): Promise<boolean> {
  try {
    await action();
    return true;
  } catch (error) {
    Alert.alert(
      'Could not save changes',
      error instanceof Error ? error.message : 'Please try again.',
    );
    return false;
  }
}
