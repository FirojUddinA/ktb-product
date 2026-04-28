jQuery(function ($) {
  const $searchInput = $("#ktb-products-search-input");
  const $resetBtn    = $("#ktb-products-reset-btn");
  const $grid        = $("#ktb-products-grid");
  const $skeletons   = $("#ktb-products-skeletons");
  const $loadMore    = $("#ktb-products-load-more");
  const $noResults   = $("#ktb-products-no-results");

  let currentPage   = 1;
  let currentSearch = "";
  let loading       = false;

  const data = ktbManufacturerProducts;

  // ─── Skeleton Helpers ───────────────────────────────────────────────

  function createSkeletons(count) {
    count = count || 4;
    const template = document.getElementById("ktb-skeleton-template");
    if (!template) return document.createDocumentFragment();
    const fragment = document.createDocumentFragment();
    for (let i = 0; i < count; i++) {
      fragment.appendChild(template.content.cloneNode(true));
    }
    return fragment;
  }

  function showSkeletons(append) {
    if (!append) {
      $grid.empty();
      $skeletons.empty().append(createSkeletons(8)).show();
    } else {
      $grid.append(createSkeletons(4));
    }
  }

  function hideSkeletons() {
    $skeletons.hide().empty();
  }

  // FIX: specific selector — was ".skeleton" which could match real cards
  function removeAppendedSkeletons() {
    $grid.find(".product-card.skeleton").remove();
  }

  // ─── Load Products ──────────────────────────────────────────────────

  function loadProducts(page, search, append) {
    page   = page   || 1;
    search = search || "";
    append = !!append;

    // FIX: hard guard — never fire a second request while one is in flight
    if (loading) return;
    loading = true;

    showSkeletons(append);

    if (!append) {
      $loadMore.hide();
    }

    $.ajax({
      url:    data.ajaxUrl,
      method: "POST",
      data: {
        action:          "ktb_load_manufacturer_products",
        nonce:           data.nonce,
        page:            page,
        posts_per_page:  data.postsPerPage,
        search:          search,
        manufacturer_id: data.manufacturerId,
        read_more_text:  data.readMoreText,
      },

      success: function (res) {
        if (!res.success) {
          hideSkeletons();
          return;
        }

        if (!append) {
          hideSkeletons();
          $grid.html(res.data.html || "");
        } else {
          removeAppendedSkeletons();
          $grid.append(res.data.html || "");
        }

        $loadMore.toggle(!!res.data.has_more);
        $noResults.toggle(res.data.total_found === 0 && page === 1);

        currentPage   = page;
        currentSearch = search;
      },

      error: function () {
        hideSkeletons();
        console.error("AJAX request failed");
      },

      complete: function () {
        loading = false;
      },
    });
  }

  // ─── Events ─────────────────────────────────────────────────────────

  // FIX: guard against repeat keypresses while a request is in flight
  $searchInput.on("keydown", function (e) {
    if (e.key !== "Enter") return;
    if (loading) return;
    const val = $(this).val().trim();
    currentPage = 1;
    loadProducts(1, val, false);
    $resetBtn.toggle(!!val);
  });

  $resetBtn.on("click", function () {
    if (loading) return;
    $searchInput.val("");
    currentPage = 1;
    loadProducts(1, "", false);
    $resetBtn.hide();
  });

  $loadMore.on("click", "#ktb-load-more-btn", function (e) {
    e.preventDefault();
    loadProducts(currentPage + 1, currentSearch, true);
  });

  // ─── Initial load ───────────────────────────────────────────────────

  if (data.manufacturerId > 0) {
    loadProducts(1, "");
  } else {
    $noResults.show().find("p").text("Manufacturer not found.");
  }
});
