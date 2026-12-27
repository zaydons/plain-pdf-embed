# Security policy

## Supported versions

Only the latest release of Zeeblefoon PDF Embed on WordPress.org gets security fixes.

## Reporting a vulnerability

Please report it privately, not in a public issue or support forum post:

- On GitHub: open the repository's **Security** tab and choose **Report a vulnerability**.
- Or email the WordPress.org Plugins Team at plugins@wordpress.org, which handles security reports for every plugin in the directory.

Include the plugin version, the steps or shortcode that trigger the problem, and what an attacker could do with it. You should get a reply within a week. Once a fix is released, the report can be made public.

## How the plugin is checked

On every change (GitHub Actions, see `.github/workflows/`) and again every Monday (`bin/weekly-check.sh`), the plugin goes through Psalm taint analysis, WordPress Plugin Check, the WordPress Coding Standards security sniffs, and the end-to-end tests on the supported WordPress and PHP versions.
