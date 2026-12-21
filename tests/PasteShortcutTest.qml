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
    TextInput {
      id: clipboardSeed
      visible: false
    }
    Column {
      x: 10
      y: 10
      width: 480
      height: 710
      EditorShortcuts { id: shortcuts; active: true }
      ThemeInstallPanel { id: panel; width: 480; height: 710; host: testHost }
    }
    TestCase {
      name: "PasteShortcut"
      when: window.visible
      function seedClipboard(value) {
        clipboardSeed.text = value
        clipboardSeed.selectAll()
        clipboardSeed.copy()
      }
      function test_01_ctrl_shift_v_and_meta_v_paste_url_into_url_field() {
        mouseClick(findChild(panel, "installThemeUrlButton"))
        verify(panel.urlOpen)
        var field = findChild(panel, "themeRepositoryUrlField")
        var button = findChild(panel, "confirmThemeUrlInstallButton")
        field.text = ""
        field.forceActiveFocus()
        tryCompare(shortcuts, "focusedEditor", field, 1000)

        var url = "https://github.com/example/omarchy-direct-theme"
        seedClipboard(url)
        keyClick(Qt.Key_V, Qt.ControlModifier | Qt.ShiftModifier)
        compare(field.text, url)
        verify(button.enabled)

        field.text = ""
        keyClick(Qt.Key_V, Qt.MetaModifier)
        compare(field.text, url)
        verify(button.enabled)
      }
      function test_02_paste_and_copy_shortcuts_work_in_search_field() {
        var search = findChild(panel, "installSearchField")
        search.text = ""
        search.forceActiveFocus()
        tryCompare(shortcuts, "focusedEditor", search, 1000)

        seedClipboard("https://github.com/example/copied-theme")
        keyClick(Qt.Key_V, Qt.ControlModifier | Qt.ShiftModifier)
        compare(search.text, "https://github.com/example/copied-theme")

        search.text = "amber-theme"
        search.selectAll()
        keyClick(Qt.Key_C, Qt.ControlModifier | Qt.ShiftModifier)
        search.text = ""
        keyClick(Qt.Key_V, Qt.MetaModifier)
        compare(search.text, "amber-theme")
      }
      function cleanup() { console.log("PASTE TEST", qtest_results.functionName, qtest_results.failed) }
      function cleanupTestCase() { console.log("PASTE FAIL COUNT", qtest_results.failCount); Qt.quit() }
    }
  }
}
