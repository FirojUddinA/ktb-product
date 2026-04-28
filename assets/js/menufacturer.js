/**
 * manufacturer-search.js
 * Live AJAX search + pagination for [manufacturers_grid] shortcode
 * Works with your existing class-manufacturer.php
 */

jQuery(document).ready(function ($) {
  "use strict";

  // Config
  const $wrapper = $(".ktb-manufacturers-wrapper");
  const $searchInput = $("#ktb-manufacturer-search");
  const $results = $("#ktb-manufacturer-results");
  const $pagination = $("#ktb-manufacturer-pagination");
  const perPage = parseInt(
    $wrapper.find(".ktb-manufacturers-grid").data("per-page") || 12,
  );

  let currentPage = 1;
  let isLoading = false;
  let searchTimer;

  // Main AJAX function
  function loadManufacturers(search = "", page = 1) {
    if (isLoading) return;
    isLoading = true;

    $results
      .addClass("loading")
      .html('<div class="ktb-loading">Hersteller wird gesucht...</div>');

    $.ajax({
      url: mfgSearch.ajax_url,
      method: "POST",
      data: {
        action: "mfg_search",
        search: search.trim(),
        page: page,
        per_page: perPage,
        nonce: mfgSearch.nonce,
      },
      success: function (response) {
        if (response.success) {
          $results.removeClass("loading").html(response.data.html);
          $pagination.html(response.data.pagination);
          currentPage = page;

          // Smooth scroll to results
          $("html, body").animate(
            {
              scrollTop: $results.offset().top - 100,
            },
            400,
          );
        } else {
          $results.html(
            '<p class="ktb-no-results">Error loading manufacturers.</p>',
          );
        }
      },
      error: function () {
        $results.html(
          '<p class="ktb-no-results">Connection error. Please try again.</p>',
        );
      },
      complete: function () {
        isLoading = false;
      },
    });
  }

  // Live search with debounce
  $searchInput.on("input", function () {
    clearTimeout(searchTimer);
    const query = $(this).val();

    searchTimer = setTimeout(function () {
      loadManufacturers(query, 1);
    }, 400); // 400ms delay
  });

  // Pagination click
  $pagination.on("click", ".ktb-page-link", function (e) {
    e.preventDefault();
    if ($(this).hasClass("active")) return;

    const page = parseInt($(this).data("page"));
    const search = $searchInput.val();
    loadManufacturers(search, page);
  });

  // Initial load (in case JS is delayed)
  if (
    $results.children().length === 0 ||
    $results.find(".ktb-manufacturer-card").length === 0
  ) {
    loadManufacturers();
  }
});
