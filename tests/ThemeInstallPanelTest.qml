import QtQuick
import QtQuick.Window
import QtTest
import Quickshell
import qs.Commons
import qs.Commons as Commons

ShellRoot {
  Window {
    id: window
    visible: true
    width: 500
    height: 730
    color: Commons.Color.popups.background
    Item {
      id: testHost
      property bool busy: false
      property string helper: Qt.resolvedUrl("catalog-fixture.php").toString().replace(/^file:\/\//, "")
      property var helperPrefix: ["php", "-n"]
      property string themeFont: Style.font.family
      function text(key) { return strings.t(key) }
      function close() {}
      Commons.Translations { id: strings; directory: Qt.resolvedUrl("i18n") }
    }
    ThemeInstallPanel { id: panel; x: 10; y: 10; width: 480; height: 710; host: testHost }
    TestCase {
      name: "ThemeInstallPanel"
      when: window.visible
      function initTestCase() { panel.activate(); tryCompare(panel,"loaded",true,5000) }
      function init() { tryCompare(panel,"busy",false,5000); panel.focusTarget.text=""; wait(40) }
      function list() { return findChild(panel,"installResultsList") }
      function test_01_typeahead_and_clear() {
        compare(panel.results.length,2)
        panel.focusTarget.text="élodie amber"; compare(panel.results.length,1)
        verify(!panel.busy);wait(40)
        mouseClick(findChild(panel.focusTarget,"clearSearchButton")); compare(panel.results.length,2)
        panel.focusTarget.text="nothing here";compare(panel.results.length,0)
        panel.focusTarget.forceActiveFocus();keyClick(Qt.Key_Escape);compare(panel.focusTarget.text,"")
      }
      function test_02_install_is_confirmed_and_apply_is_separate() {
        panel.focusTarget.text="amber";wait(40)
        var button=findChild(list().itemAtIndex(0),"catalogInstallButton")
        compare(button.text,"Install");mouseClick(button)
        verify(panel.busy);verify(!panel.results[0].installed);verify(!panel.results[0].active)
        tryCompare(panel,"busy",false,5000);verify(panel.results[0].installed);verify(!panel.results[0].active)
        button=findChild(list().itemAtIndex(0),"catalogInstallButton");compare(button.text,"Apply")
        mouseClick(button);verify(!panel.results[0].active)
        tryCompare(panel,"busy",false,5000);verify(panel.results[0].active)
        button=findChild(list().itemAtIndex(0),"catalogInstallButton");compare(button.text,"Active");verify(!button.enabled)
      }
      function test_03_about_preserves_entries_and_text_is_literal() {
        panel.focusTarget.text="literal";wait(40)
        var button=findChild(list().itemAtIndex(0),"catalogSourceButton")
        compare(button.tooltipText,"About <b>Literal theme</b>")
        mouseClick(button);tryCompare(panel,"busy",false,5000);compare(panel.entries.length,2)
        compare(panel.results[0].name,"<b>Literal theme</b>")
        grabImage(panel).save(Qt.resolvedUrl("theme-install-test.png").toString().replace(/^file:\/\//,""))
      }
      function test_04_refresh() {
        mouseClick(findChild(panel,"refreshCatalogButton"));verify(panel.busy)
        tryCompare(panel,"busy",false,5000);verify(!panel.failed);compare(panel.entries.length,2)
      }
      function test_05_url_install_works_without_catalog_and_waits_for_apply() {
        panel.entries=[];panel.loaded=false
        mouseClick(findChild(panel,"installThemeUrlButton"));verify(panel.urlOpen)
        var field=findChild(panel,"themeRepositoryUrlField");field.text="https://github.com/example/omarchy-direct-theme"
        wait(40)
        var button=findChild(panel,"confirmThemeUrlInstallButton");verify(button.enabled);mouseClick(button)
        verify(panel.busy);compare(panel.installedTheme,null)
        tryCompare(panel,"busy",false,5000);compare(panel.installedTheme.id,"direct-theme");verify(!panel.installedTheme.active);compare(button.text,"Apply")
        mouseClick(button);verify(!panel.installedTheme.active);tryCompare(panel,"busy",false,5000);verify(panel.installedTheme.active);verify(!button.enabled)
        field.text="ext::touch nope";compare(panel.installedTheme,null);verify(!button.enabled)
      }
      function test_06_pasted_url_in_search_offers_install_and_separate_apply() {
        panel.urlOpen=false
        panel.focusTarget.text="https://bjarneo.github.io/pristine/#omarchy"
        wait(40)
        verify(panel.searchIsUrl)
        var form=findChild(panel,"searchUrlInstallForm");verify(form.visible)
        tryVerify(function() { return panel.activeUrlCandidate !== null && !panel.busy }, 3000)
        compare(findChild(form,"urlPreviewCounter").text,"1 / 2 · Nøkken")
        wait(20)
        mouseClick(findChild(form,"urlPreviewNextButton"))
        compare(findChild(form,"urlPreviewCounter").text,"2 / 2 · Omarchy")
        var button=findChild(panel,"confirmSearchUrlInstallButton")
        tryVerify(function() { return button.visible && button.width > 0 }, 1000)
        wait(20)
        verify(button.enabled || panel.activeUrlCandidate.active)
      }
      function cleanup() { console.log("INSTALL TEST",qtest_results.functionName,qtest_results.failed) }
      function cleanupTestCase() { console.log("THEME INSTALL FAIL COUNT",qtest_results.failCount);Qt.quit() }
    }
  }
}
