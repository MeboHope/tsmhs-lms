<!-- ====================== FOOTER ====================== -->
<footer class="bg-gray-900 text-gray-400 py-16">
    <div class="max-w-7xl mx-auto px-8">
        <div class="grid md:grid-cols-2 lg:grid-cols-5 gap-10">
            
            <!-- About -->
            <div class="lg:col-span-2">
                <div class="flex items-center gap-3 mb-6">
                    <div class="w-11 h-11 bg-indigo-600 text-white rounded-2xl flex items-center justify-center text-3xl">🫀</div>
                    <div>
                        <span class="text-white text-2xl font-bold">TSMHS</span>
                        <p class="text-xs text-gray-500 -mt-1">Thika School of Medical and Health Sciences</p>
                    </div>
                </div>
                <p class="text-gray-400 leading-relaxed mb-8 text-sm">
                    Empowering the next generation of healthcare professionals through innovative medical education, 
                    clinical excellence, and cutting-edge technology since 1999.
                </p>
                <div class="flex gap-5 text-2xl">
                    <a href="#" class="hover:text-white transition-colors"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" class="hover:text-white transition-colors"><i class="fab fa-instagram"></i></a>
                    <a href="#" class="hover:text-white transition-colors"><i class="fab fa-linkedin-in"></i></a>
                    <a href="#" class="hover:text-white transition-colors"><i class="fab fa-youtube"></i></a>
                </div>
            </div>

            <!-- Quick Links -->
            <div>
                <h4 class="text-white font-semibold mb-5 text-base">Quick Links</h4>
                <ul class="space-y-3 text-sm">
                    <li><a href="about.php" class="hover:text-white transition-colors">About Us</a></li>
                    <li><a href="courses.php" class="hover:text-white transition-colors">All Courses</a></li>
                    <li><a href="admissions.php" class="hover:text-white transition-colors">Admissions</a></li>
                    <li><a href="fee.php" class="hover:text-white transition-colors">Fee Structure</a></li>
                    <li><a href="scholarships.php" class="hover:text-white transition-colors">Scholarships</a></li>
                    <li><a href="results.php" class="hover:text-white transition-colors">Results</a></li>
                </ul>
            </div>

            <!-- Programs -->
            <div>
                <h4 class="text-white font-semibold mb-5 text-base">Programs</h4>
                <ul class="space-y-3 text-sm">
                    <li><a href="#" class="hover:text-white transition-colors">MBBS</a></li>
                    <li><a href="#" class="hover:text-white transition-colors">BDS</a></li>
                    <li><a href="#" class="hover:text-white transition-colors">B.Sc Nursing</a></li>
                    <li><a href="#" class="hover:text-white transition-colors">PharmD</a></li>
                    <li><a href="#" class="hover:text-white transition-colors">Postgraduate</a></li>
                    <li><a href="#" class="hover:text-white transition-colors">Diplomas & Certificates</a></li>
                </ul>
            </div>

            <!-- Contact -->
            <div>
                <h4 class="text-white font-semibold mb-5 text-base">Contact Us</h4>
                <div class="space-y-4 text-sm">
                    <div class="flex gap-3">
                        <i class="fas fa-map-marker-alt text-indigo-400 mt-1"></i>
                        <div>Thika, Kiambu County<br>Kenya</div>
                    </div>
                    <div class="flex gap-3">
                        <i class="fas fa-phone-alt text-indigo-400 mt-1"></i>
                        <div>+254 717 310 141</div>
                    </div>
                    <div class="flex gap-3">
                        <i class="fas fa-envelope text-indigo-400 mt-1"></i>
                        <div>tsmhs@mombasa.ac.ke</div>
                    </div>
                </div>

                <!-- Newsletter -->
                <div class="mt-10">
                    <h5 class="text-white text-sm font-semibold mb-3">Stay Updated</h5>
                    <form class="flex" action="newsletter.php" method="POST">
                        <input type="email" name="email" placeholder="Your email" 
                               class="bg-gray-800 border border-gray-700 text-white px-5 py-3 rounded-l-2xl text-sm flex-1 outline-none">
                        <button type="submit" 
                                class="bg-indigo-600 hover:bg-indigo-700 px-6 rounded-r-2xl text-white text-sm font-medium">
                            Join
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Bottom Bar -->
        <div class="border-t border-gray-800 mt-16 pt-8 text-center text-xs text-gray-500 flex flex-col md:flex-row justify-between items-center gap-6">
            <p>&copy; <?php echo date('Y'); ?> Thika School of Medical and Health Sciences. All Rights Reserved.</p>
            <div class="flex gap-6">
                <a href="privacy.php" class="hover:text-gray-300">Privacy Policy</a>
                <a href="terms.php" class="hover:text-gray-300">Terms of Service</a>
                <a href="sitemap.php" class="hover:text-gray-300">Sitemap</a>
                <a href="accessibility.php" class="hover:text-gray-300">Accessibility</a>
            </div>
        </div>
    </div>
</footer>

<!-- Back to Top -->
<button onclick="window.scrollTo({top: 0, behavior: 'smooth'})" 
        class="fixed bottom-8 right-8 bg-indigo-600 text-white w-12 h-12 rounded-2xl shadow-xl hover:bg-indigo-700 transition-all flex items-center justify-center z-50 text-xl">
    ↑
</button>

<script src="js/main.js"></script>
</body>
</html>