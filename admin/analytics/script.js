(() => {
  const {
    createElement: h,
    Fragment,
    useEffect,
    useState
  } = wp.element;
  const { __ } = wp.i18n;
  const {
    Button,
    Dropdown,
    FormTokenField,
    Notice
  } = wp.components;
  const {
    ReportFilters,
    TableCard
  } = wc.components;
  const {
    appendTimestamp,
    getCurrentDates,
    getDateParamsFromQuery,
    isoDateFormat
  } = wc.date;
  const { updateQueryString } = wc.navigation;
  const defaultDateRange = wcSettings.admin?.wcAdminSettings?.woocommerce_default_date_range || 'period=month&compare=previous_year';

  const infoLabel = (label, text) => h('span', {
    style: {
      display: 'inline-flex',
      alignItems: 'center',
      gap: '4px'
    }
  }, label, h(Dropdown, {
    style: { display: 'flex' },
    focusOnMount: true,
    popoverProps: { placement: 'bottom-end' },
    renderToggle: ({
      isOpen,
      onToggle
    }) => h(Button, {
      icon: 'info-outline',
      iconSize: 16,
      label: text,
      showTooltip: false,
      onClick: onToggle,
      'aria-expanded': isOpen,
      style: {
        width: '16px',
        height: '16px',
        minWidth: 0,
        padding: 0,
        color: '#757575'
      }
    }),
    renderContent: () => h('p', {
      style: {
        margin: 0,
        padding: '4px',
        width: '280px',
        fontSize: '13px',
        lineHeight: 1.5,
        whiteSpace: 'normal',
        textAlign: 'left'
      }
    }, text)
  }));

  const BundlesReport = ({
    query,
    path
  }) => {
    const {
      period,
      compare,
      before,
      after
    } = getDateParamsFromQuery(query, defaultDateRange);
    const {
      primary,
      secondary
    } = getCurrentDates(query, defaultDateRange);
    const range = {
      after: appendTimestamp(primary.after, 'start'),
      before: appendTimestamp(primary.before, 'end')
    };
    const [report, setReport] = useState({
      status: 'loading',
      bundles: []
    });

    useEffect(() => {
      let stale = false;
      const params = new URLSearchParams({
        action: 'wc_bundles_analytics',
        nonce: wcBundlesAnalytics.nonce, ...range
      });

      setReport({
        status: 'loading',
        bundles: []
      });
      fetch(`${window.ajaxurl}?${params}`).then((response) => response.json()).then((result) => {
        if (!result?.success) {
          throw new Error();
        }

        !stale && setReport({
          status: 'ok',
          bundles: result.data
        });
      }).catch(() => !stale && setReport({
        status: 'error',
        bundles: []
      }));

      return () => {
        stale = true;
      };
    }, [range.after, range.before]);

    const loaded = report.bundles.map((bundle) => ({
      ...bundle,
      label: report.bundles.some((other) => other.id !== bundle.id && other.title === bundle.title) ? `${bundle.title} (#${bundle.id})` : bundle.title
    }));
    const selected = String(query.bundle || '').split(',').filter(Boolean).map(Number);
    const visible = selected.length ? loaded.filter((bundle) => selected.includes(bundle.id)) : loaded;
    const rows = visible.map((bundle) => [
      {
        display: bundle.label,
        value: bundle.label
      }, {
        display: bundle.sets.toLocaleString(),
        value: bundle.sets
      }
    ]);

    return h(Fragment, null,
      h('style', null, `
        .woocommerce-filters-date__content-controls > .woocommerce-filters-date__text,
        .woocommerce-filters-date__content-controls > .woocommerce-segmented-selection,
        .woocommerce-filters .woocommerce-dropdown-button__labels span + span { display: none; }
        .wc-bundles-analytics-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 0 16px; }
        .wc-bundles-analytics-filters .woocommerce-filters { flex: 0 0 380px; max-width: 100%; }
        .wc-bundles-analytics-filters .woocommerce-filters-filter { width: 100%; }
        .wc-bundles-analytics-search { flex: 1 1 320px; max-width: 480px; margin: 0 0 24px; }
        .wc-bundles-analytics-search .components-form-token-field__input-container { position: relative; min-height: 50px; padding: 3px 8px 0; border-radius: 4px; background: #fff; }
        .wc-bundles-analytics-search .components-form-token-field__suggestions-list { position: absolute; z-index: 10; top: 100%; right: -1px; left: -1px; border: 1px solid #757575; border-radius: 0 0 4px 4px; background: #fff; }
        .wc-bundles-analytics-search .components-form-token-field__input-container:not(.is-active) { border-color: #757575; }
        .wc-bundles-analytics-search .components-form-token-field__label { margin-bottom: 7px; color: inherit; font-size: 13px; font-weight: 400; text-transform: none; }
      `), h('div', { className: 'wc-bundles-analytics-filters' }, h(ReportFilters, {
        query,
        path,
        report: 'bundles',
        isoDateFormat,
        dateQuery: {
          period,
          compare,
          before,
          after,
          primaryDate: primary,
          secondaryDate: secondary
        }
      }), h('div', { className: 'wc-bundles-analytics-search' }, h(FormTokenField, {
        label: __('Bundle', 'wc-bundles'),
        placeholder: __('All bundles', 'wc-bundles'),
        value: selected.map((id) => loaded.find((bundle) => bundle.id === id)?.label ?? String(id)),
        suggestions: loaded.map((bundle) => bundle.label),
        onChange: (labels) => updateQueryString({
          bundle: labels.map((label) => loaded.find((bundle) => bundle.label === label)?.id ?? label).join(',')
        }),
        __experimentalValidateInput: (label) => loaded.some((bundle) => bundle.label === label),
        __experimentalExpandOnFocus: true,
        help: '',
        __next40pxDefaultSize: true,
        __nextHasNoMarginBottom: true
      }))),
      report.status === 'error' ? h(Notice, {
        status: 'error',
        isDismissible: false
      }, __('The report could not be loaded. Reload the page and try again.', 'wc-bundles')) : h(TableCard, {
        title: __('Bundles', 'wc-bundles'),
        isLoading: report.status === 'loading',
        headers: [
          {
            key: 'title',
            label: __('Bundle', 'wc-bundles'),
            required: true,
            isLeftAligned: true
          }, {
            key: 'sets',
            label: infoLabel(__('Sets sold', 'wc-bundles'), __('How many times the bundle was bought in this period. Extra units of just one of its products don\'t count as another bundle. Refunded orders still count.', 'wc-bundles')),
            required: true,
            isNumeric: true
          }
        ],
        rows,
        rowsPerPage: Math.max(rows.length, 1),
        totalRows: rows.length,
        summary: [{
          label: __('sets sold', 'wc-bundles'),
          value: visible.reduce((total, bundle) => total + bundle.sets, 0).toLocaleString()
        }],
        showMenu: false,
        query
      }));
  };

  wp.hooks.addFilter('woocommerce_admin_reports_list', 'wc-bundles', (reports) => [
    ...reports, {
      report: 'bundles',
      title: __('Bundles', 'wc-bundles'),
      component: BundlesReport
    }
  ]);
})();
