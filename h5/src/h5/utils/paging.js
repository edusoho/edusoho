export function mergePagingResult(currentItems, response) {
  const items = Array.isArray(currentItems) ? currentItems : [];
  const pageItems = response && Array.isArray(response.data) ? response.data : [];
  const mergedItems = [...items, ...pageItems];
  const total = Number(response && response.paging && response.paging.total);
  const hasValidTotal = Number.isFinite(total) && total >= 0;

  return {
    items: mergedItems,
    offset: mergedItems.length,
    finished:
      pageItems.length === 0 ||
      (hasValidTotal && mergedItems.length >= total),
  };
}
