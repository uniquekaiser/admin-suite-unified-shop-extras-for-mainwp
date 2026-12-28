"""Fast failure cases for the release gate. Full acceptance uses check.py."""
import tempfile
import unittest
import zipfile
from pathlib import Path

from check import inspect, PRODUCTS


class PackageTests(unittest.TestCase):
    def test_editions(self):
        with tempfile.TemporaryDirectory() as temp:
            for product, handler in PRODUCTS.items():
                for lite in (True, False):
                    slug = product + ("-lite" if lite else "")
                    path = Path(temp) / (slug+"-1.0.0.zip")
                    with self.subTest(product=product, lite=lite):
                        with zipfile.ZipFile(path, "w") as z:
                            z.writestr(slug+"/"+slug+".php", "<?php\n * Version: 1.0.0\n")
                        with self.assertRaisesRegex(ValueError, "missing MainWP"):
                            inspect(path, slug, product)
                        with zipfile.ZipFile(path, "a") as z:
                            z.writestr(slug+"/includes/"+handler, "")
                            if not lite:
                                z.writestr(slug+"/includes/mainwp-activation.php", "")
                        if not lite:
                            with self.assertRaisesRegex(ValueError, "wrong edition"):
                                inspect(path, slug, product)
                            with zipfile.ZipFile(path, "a") as z:
                                z.writestr(slug+"/includes/mainwp-setting.php", "")
                        self.assertEqual(inspect(path, slug, product), "1.0.0")
                        with zipfile.ZipFile(path, "a") as z:
                            z.writestr(slug+"/includes/mainwp-activation.php" if lite else slug+"/../unsafe.php", "")
                        with self.assertRaises(ValueError):
                            inspect(path, slug, product)


if __name__ == "__main__":
    unittest.main()
