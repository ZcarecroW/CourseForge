/**
 * Escape closes what slides over the page.
 *
 * On a narrow screen the lists and panels beside a view become drawers with a
 * scrim behind them - the shape of a dialog, so they close the way a dialog
 * does. A dialog on top answers first, because that is the layer somebody is
 * looking at, and so does anything inside the drawer that had a use for the key
 * and said so by preventing its default.
 */
import { onMounted, onBeforeUnmount } from 'vue';
import { anyDialogOpen } from '@/components/AppModal.js';

/** @param {...import('vue').Ref<boolean>} drawers  each is set to false */
export function closeOnEscape(...drawers) {
  const onKey = (event) => {
    if (event.key !== 'Escape' || event.defaultPrevented || anyDialogOpen()) return;
    drawers.forEach((drawer) => { drawer.value = false; });
  };
  onMounted(() => document.addEventListener('keydown', onKey));
  onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
}
