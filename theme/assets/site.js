(() => {
  document.documentElement.classList.add("js");
  const nav = document.querySelector("#primary-nav");
  const navToggle = document.querySelector(".nav-toggle");
  if (!nav || !navToggle) return;

  const closeNav = () => {
    nav.classList.remove("is-open");
    navToggle.setAttribute("aria-expanded", "false");
    navToggle.setAttribute("aria-label", "Открыть меню");
  };
  navToggle.addEventListener("click", () => {
    const open = navToggle.getAttribute("aria-expanded") !== "true";
    nav.classList.toggle("is-open", open);
    navToggle.setAttribute("aria-expanded", String(open));
    navToggle.setAttribute(
      "aria-label",
      open ? "Закрыть меню" : "Открыть меню",
    );
  });

  const submenus = [...nav.querySelectorAll(".menu-item-has-children")];
  submenus.forEach((item, index) => {
    const toggle = item.querySelector(":scope > .submenu-toggle");
    const submenu = item.querySelector(":scope > .sub-menu");
    if (!toggle || !submenu) return;
    submenu.id = `submenu-${index}`;
    toggle.setAttribute("aria-controls", submenu.id);
    const setOpen = (open) => {
      item.classList.toggle("is-open", open);
      toggle.setAttribute("aria-expanded", String(open));
    };
    toggle.addEventListener("click", () =>
      setOpen(!item.classList.contains("is-open")),
    );
    item.addEventListener("mouseenter", () => {
      if (matchMedia("(hover: hover)").matches) setOpen(true);
    });
    item.addEventListener("mouseleave", () => {
      if (!item.contains(document.activeElement)) setOpen(false);
    });
    item.addEventListener("focusin", (event) => {
      if (event.target !== toggle) setOpen(true);
    });
    item.addEventListener("focusout", () =>
      requestAnimationFrame(() => {
        if (!item.contains(document.activeElement)) setOpen(false);
      }),
    );
    item.addEventListener("keydown", (event) => {
      if (event.key === "Escape") {
        setOpen(false);
        toggle.focus();
        event.stopPropagation();
      }
    });
  });
  nav
    .querySelectorAll("a")
    .forEach((link) => link.addEventListener("click", closeNav));
  document.addEventListener("click", (event) => {
    if (!nav.contains(event.target) && !navToggle.contains(event.target))
      closeNav();
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && nav.classList.contains("is-open")) {
      closeNav();
      navToggle.focus();
    }
  });
})();
