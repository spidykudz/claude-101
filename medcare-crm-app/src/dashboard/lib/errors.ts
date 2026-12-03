/** Message safe to show to the user. ApiError messages are written for the UI by the PHP API. */
export function errorMessage(error: unknown): string {
  return error instanceof Error ? error.message : 'Something went wrong. Please try again.';
}
