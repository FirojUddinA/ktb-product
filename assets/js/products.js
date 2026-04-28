jQuery(function ($) {
  const $searchInput = $("#ktb-products-search-input");
  const $resetBtn    = $("#ktb-products-reset-btn");
  const $grid        = $("#ktb-products-grid");
  const $loadMore    = $("#ktb-products-load-more");
  const $noResults   = $("#ktb-products-no-results");

  let currentPage   = 1;
  let currentSearch = "";
  let loading       = false;

  // ─── Skeleton Helpers ───────────────────────────────────────────────

  function createSkeletons(count) {
    count = count || 1;
    const template = document.getElementById("ktb-skeleton-template");
    if (!template) {
      console.warn("Skeleton template not found in DOM");
      return document.createDocumentFragment();
    }
    const fragment = document.createDocumentFragment();
    for (let i = 0; i < count; i++) {
      fragment.appendChild(template.content.cloneNode(true));
    }
    return fragment;
  }

  function showInitialSkeletons() {
    $grid.addClass("loading-state").empty();
    $grid.append(createSkeletons(6));
  }

  function appendMoreSkeletons() {
    $grid.append(createSkeletons(4));
  }

  // FIX: specific selector prevents accidentally removing real cards
  function removeSkeletons() {
    $grid.removeClass("loading-state");
    $grid.find(".product-card.skeleton").remove();
  }

  // ─── Load Products ──────────────────────────────────────────────────

  function loadProducts(page, search) {
    page   = page   || 1;
    search = search || "";

    // FIX: hard guard — never fire a second request while one is in flight
    if (loading) return;
    loading = true;

    $loadMore.hide();

    if (page === 1) {
      showInitialSkeletons();
    } else {
      appendMoreSkeletons();
    }

    $.ajax({
      url:    ktbProductsAjax.ajaxUrl,
      method: "POST",
      data: {
        action:         "ktb_load_more_products",
        nonce:          ktbProductsAjax.nonce,
        lang:           ktbProductsAjax.currentLang,
        page:           page,
        posts_per_page: ktbProductsAjax.postsPerPage,
        search:         search,
        read_more:      ktbProductsAjax.readMoreText,
      },

      success: function (res) {
        if (!res.success) {
          removeSkeletons();
          return;
        }

        if (page === 1) {
          removeSkeletons();
          $grid.html(res.data.html || "");
        } else {
          removeSkeletons();
          $grid.append(res.data.html || "");
        }

        $loadMore.toggle(!!res.data.has_more);
        $noResults.toggle(res.data.total_found === 0 && page === 1);

        currentPage   = page;
        currentSearch = search;
      },

      error: function (xhr, status, error) {
        console.error("AJAX error:", status, error);
        removeSkeletons();
      },

      complete: function () {
        loading = false;
      },
    });
  }

  // ─── Events ─────────────────────────────────────────────────────────

  // FIX: guard against repeated Enter keypresses while a request is in flight
  $searchInput.on("keydown", function (e) {
    if (e.key !== "Enter") return;
    if (loading) return;
    const val = $(this).val().trim();
    currentPage = 1;
    loadProducts(1, val);
    $resetBtn.toggle(!!val);
  });

  $resetBtn.on("click", function () {
    if (loading) return;
    $searchInput.val("");
    currentPage = 1;
    loadProducts(1, "");
    $resetBtn.hide();
  });

  $loadMore.on("click", "#ktb-load-more-btn", function (e) {
    e.preventDefault();
    loadProducts(currentPage + 1, currentSearch);
  });

  // ─── Initial load ───────────────────────────────────────────────────
  loadProducts(1, "");
});
