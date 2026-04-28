jQuery(document).ready(function ($) {
  "use strict";

  const $wrapper     = $(".ktb-manufacturers-wrapper");
  const $searchInput = $("#ktb-manufacturers-search");
  const $resetBtn    = $("#ktb-manufacturers-reset-btn");
  const $results     = $("#ktb-manufacturers-results");
  const $pagination  = $("#ktb-manufacturers-pagination");

  const perPage = parseInt($wrapper.data("per-page") || 12, 10);

  let isLoading = false;

  // ─── Skeleton Helpers ───────────────────────────────────────────────

  function createSkeleton(count) {
    count = count || 8;
    const template = document.getElementById("ktb-manufacturer-skeleton");
    if (!template) return document.createDocumentFragment();
    const fragment = document.createDocumentFragment();
    for (let i = 0; i < count; i++) {
      fragment.appendChild(template.content.cloneNode(true));
    }
    return fragment;
  }

  // FIX: specific selector — was just ".skeleton" which is too broad
  function removeSkeletons() {
    $results.removeClass("loading-state");
    $results.find(".ktb-manufacturer-card.skeleton").remove();
  }

  // ─── Load Manufacturers ─────────────────────────────────────────────

  function loadManufacturers(search, page) {
    search = search || "";
    page   = page   || 1;

    // FIX: hard guard — never fire a second request while one is in flight
    if (isLoading) return;
    isLoading = true;

    $results.addClass("loading-state").empty();
    $results.append(createSkeleton(8));

    $.ajax({
      url:    ktbManufacturers.ajaxurl,
      method: "POST",
      data: {
        action:   "ktb_manufacturers_search",
        search:   search.trim(),
        page:     page,
        per_page: perPage,
        nonce:    ktbManufacturers.nonce,
      },

      success: function (response) {
        removeSkeletons();

        if (!response.success) {
          $results.html('<p class="ktb-no-results">Fehler beim Laden der Hersteller.</p>');
          $pagination.empty();
          return;
        }

        $results.html(response.data.html);

        if (response.data.has_results) {
          $pagination.show().html(response.data.pagination || "");
        } else {
          $pagination.hide().empty();
        }

        $("html, body").animate({ scrollTop: $results.offset().top - 120 }, 400);
      },

      error: function (xhr, status, error) {
        console.error("AJAX Error:", status, error);
        removeSkeletons();
        $results.html('<p class="ktb-no-results">Verbindungsfehler. Bitte versuchen Sie es erneut.</p>');
        $pagination.empty();
      },

      complete: function () {
        isLoading = false;
      },
    });
  }

  // ─── Events ─────────────────────────────────────────────────────────

  // FIX: "input" event only fires loadManufacturers when field is FULLY CLEARED.
  // Previously it was calling loadManufacturers on every single keystroke which
  // caused a flood of AJAX requests while the user was still typing.
  $searchInput.on("input", function () {
    const val = $(this).val().trim();
    $resetBtn.toggle(!!val);

    if (val === "") {
      $pagination.hide();
      loadManufacturers("", 1);
    }
  });

  // FIX: isLoading guard prevents duplicate requests when Enter is held down
  // or the mobile Go button is tapped multiple times quickly.
  $searchInput.on("keydown search", function (e) {
    if (e.type === "search" || e.key === "Enter") {
      if (isLoading) return;
      const query = $(this).val().trim();
      $pagination.hide();
      loadManufacturers(query, 1);
    }
  });

  // Reset button
  $resetBtn.on("click", function () {
    if (isLoading) return;
    $searchInput.val("");
    $resetBtn.hide();
    $pagination.hide();
    loadManufacturers("", 1);
  });

  // Pagination
  $pagination.on("click", ".page-numbers", function (e) {
    e.preventDefault();

    if (
      $(this).hasClass("current") ||
      $(this).hasClass("disabled") ||
      $(this).hasClass("dots")
    ) {
      return;
    }

    const page = parseInt($(this).data("page"), 10);
    if (isNaN(page) || page < 1) return;

    const search = $searchInput.val().trim();
    loadManufacturers(search, page);
  });
});
