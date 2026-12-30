(() => {
  const {
    createElement: h,
    Fragment
  } = wp.element;
  const {
    __,
    sprintf
  } = wp.i18n;
  const { decodeEntities } = wp.htmlEntities;
  const {
    AnalyticsError,
    ReportFilters,
    SelectControl,
    SummaryList,
    SummaryListPlaceholder,
    SummaryNumber,
    TableCard
  } = wc.components;
  const {
    appendTimestamp,
    getCurrentDates,
    getDateParamsFromQuery,
    isoDateFormat
  } = wc.date;
  const {
    getIdsFromQuery,
    onQueryChange,
    updateQueryString
  } = wc.navigation;
  const { REPORTS_STORE_NAME } = wc.data;
  const defaultDateRange = wcSettings.admin?.wcAdminSettings?.woocommerce_default_date_range || 'period=month&compare=previous_year';

  const formatNumber = (number) => wc.number.formatValue(wcSettings.currency, 'number', number);

  // Names the bundles of both periods, adding the ID when several share a title
  const getLabels = (...periods) => {
    const titles = new Map(periods.flatMap((bundles) => bundles || []).map(({
      id,
      title
    }) => [id, title]));
    const counts = new Map();

    titles.forEach((title) => counts.set(title, (counts.get(title) || 0) + 1));

    return new Map(Array.from(titles, ([id, title]) => {
      if (!title) {
        // translators: %d: bundle ID
        return [id, sprintf(__('#%d (deleted)', 'wc-bundles'), id)];
      }

      return [id, decodeEntities(title) + (counts.get(title) > 1 ? ` (#${id})` : '')];
    }));
  };

  const headers = [
    {
      key: 'title',
      label: __('Bundle', 'wc-bundles'),
      required: true,
      isLeftAligned: true,
      isSortable: true
    }, {
      key: 'sets',
      label: __('Sets sold', 'wc-bundles'),
      required: true,
      isNumeric: true,
      isSortable: true,
      defaultSort: true
    }
  ];

  const BundlesReport = ({
    query,
    path
  }) => {
    const {
      primary,
      secondary
    } = getCurrentDates(query, defaultDateRange);
    const requests = [primary, secondary].map((dates) => ({
      after: appendTimestamp(dates.after, 'start'),
      before: appendTimestamp(dates.before, 'end')
    }));
    const {
      current,
      previous,
      isLoading,
      isError
    } = wp.data.useSelect((select) => {
      const store = select(REPORTS_STORE_NAME);
      const [currentItems, previousItems] = requests.map((request) => store.getReportItems('bundles', request));

      return {
        current: currentItems.data,
        previous: previousItems.data,
        isLoading: !requests.every((request) => store.hasFinishedResolution('getReportItems', ['bundles', request])),
        isError: requests.some((request) => store.getReportItemsError('bundles', request))
      };
    }, [JSON.stringify(requests)]);

    const selected = getIdsFromQuery(query.bundles);
    const filterSelected = (bundles) => (bundles || []).filter(({ id }) => !selected.length || selected.includes(id));
    const addSets = (bundles) => bundles.reduce((total, { sets }) => total + sets, 0);
    const labels = getLabels(current, previous);
    const direction = query.order === 'asc' ? 1 : -1;
    const visible = filterSelected(current).sort((a, b) => direction * (query.orderby === 'title' ? labels.get(a.id).localeCompare(labels.get(b.id)) : a.sets - b.sets));
    const perPage = [25, 50, 75, 100].find((size) => size === Number(query.per_page)) || 25;
    // A filter can leave fewer pages than the one in the URL
    const page = Math.max(1, Math.min(parseInt(query.paged, 10) || 1, Math.ceil(visible.length / perPage)));
    const total = addSets(visible);
    const previousTotal = addSets(filterSelected(previous));

    return h(Fragment, null,
      h(ReportFilters, {
        query,
        path,
        report: 'bundles',
        isoDateFormat,
        dateQuery: {
          ...getDateParamsFromQuery(query, defaultDateRange),
          primaryDate: primary,
          secondaryDate: secondary
        }
      }),
      h(SelectControl, {
        label: __('Bundle', 'wc-bundles'),
        placeholder: selected.length ? '' : __('All bundles', 'wc-bundles'),
        multiple: true,
        isSearchable: true,
        inlineTags: true,
        showAllOnFocus: true,
        showClearButton: true,
        options: Array.from(labels, ([id, label]) => ({
          key: String(id),
          label
        })),
        selected: selected.map((id) => ({
          key: String(id),
          label: labels.get(id) || `#${id}`
        })),
        onChange: (bundles) => updateQueryString({ bundles: bundles.map(({ key }) => key).join(',') || undefined })
      }),
      isError ? h(AnalyticsError) : h(Fragment, null,
        isLoading ? h(SummaryListPlaceholder, { numberOfItems: 1 }) : h(SummaryList, null, () => [
          h(SummaryNumber, {
            key: 'sets',
            selected: true,
            label: __('Sets sold', 'wc-bundles'),
            labelTooltipText: __('Complete sets only. Refunded orders still count.', 'wc-bundles'),
            value: formatNumber(total),
            prevLabel: `${secondary.label} (${secondary.range})`,
            prevValue: formatNumber(previousTotal),
            // WooCommerce reports growth from zero as 0%, null shows N/A
            delta: total && !previousTotal ? null : wc.number.calculateDelta(total, previousTotal)
          })
        ]),
        h(TableCard, {
          title: __('Bundles', 'wc-bundles'),
          isLoading,
          headers,
          rows: visible.slice((page - 1) * perPage, page * perPage).map(({
            id,
            sets
          }) => [
            {
              display: labels.get(id),
              value: labels.get(id)
            }, {
              display: formatNumber(sets),
              value: sets
            }
          ]),
          rowsPerPage: perPage,
          totalRows: visible.length,
          summary: [
            {
              label: __('sets sold', 'wc-bundles'),
              value: formatNumber(total)
            }
          ],
          showMenu: false,
          onQueryChange,
          query: {
            ...query,
            paged: page
          }
        })
      ));
  };

  wp.hooks.addFilter('woocommerce_admin_reports_list', 'wc-bundles', (reports) => [
    ...reports, {
      report: 'bundles',
      title: __('Bundles', 'wc-bundles'),
      component: BundlesReport
    }
  ]);
})();
